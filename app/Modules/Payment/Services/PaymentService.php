<?php

declare(strict_types=1);

namespace App\Modules\Payment\Services;

use App\Modules\Order\Contracts\OrderPort;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\Payment\DTOs\PaymentData;
use App\Modules\Payment\DTOs\PaymentGatewayTransactionData;
use App\Modules\Payment\DTOs\RefundData;
use App\Modules\Payment\Enums\GatewayTransactionStatus;
use App\Modules\Payment\Enums\PaymentDirection;
use App\Modules\Payment\Enums\PaymentPurpose;
use App\Modules\Payment\Enums\PaymentStatus;
use App\Modules\Payment\Enums\RefundReasonType;
use App\Modules\Payment\Enums\RefundStatus;
use App\Modules\Payment\Events\PaymentSucceeded;
use App\Modules\Payment\Events\RefundCompleted;
use App\Modules\Payment\Events\RefundCreated;
use App\Modules\Payment\Gateways\GatewayRegistry;
use App\Modules\Payment\Models\Payment;
use App\Modules\Payment\Models\PaymentGatewayTransaction;
use App\Modules\Payment\Models\Refund;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use App\Shared\Sequences\SequenceGenerator;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Event;

final class PaymentService implements PaymentProcessor
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly SequenceGenerator $sequences,
        private readonly BusinessTime $time,
        private readonly AuditLogger $audit,
        private readonly OrderPort $orders,
        private readonly GatewayRegistry $gateways,
    ) {}

    public function recordOrderPayment(
        int $orderId,
        string $methodCode,
        string $amount,
        ?string $tenderedAmount = null,
        ?string $referenceNo = null,
        ?string $idempotencyKey = null,
        ?int $actorAdminId = null,
        ?string $note = null,
        ?string $businessDate = null,
    ): PaymentData {
        if ($idempotencyKey !== null) {
            $existing = Payment::query()->with('gatewayTransaction')->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $this->toPaymentData($existing);
            }
        }

        try {
            $payment = $this->db->transaction(function () use (
                $orderId,
                $methodCode,
                $amount,
                $tenderedAmount,
                $referenceNo,
                $idempotencyKey,
                $actorAdminId,
                $note,
                $businessDate,
            ): Payment {
                $order = $this->orders->lockOrder($orderId);

                if ($order->status === OrderStatus::CANCELLED) {
                    throw new BusinessException('Không thể ghi nhận thanh toán cho đơn hàng đã hủy.', 'payment.order_cancelled');
                }

                $applied = Money::fromDecimal($amount);
                if ($applied->amount() <= 0) {
                    throw new BusinessException('Số tiền thanh toán phải lớn hơn 0.', 'payment.invalid_amount');
                }

                $tenderedDecimal = null;
                $changeDecimal = null;
                if ($tenderedAmount !== null && $tenderedAmount !== '') {
                    $tendered = Money::fromDecimal($tenderedAmount);
                    if ($tendered->lessThan($applied)) {
                        throw new BusinessException('Số tiền khách đưa nhỏ hơn số tiền thanh toán.', 'payment.insufficient_tendered');
                    }
                    $tenderedDecimal = $tendered->toDecimal();
                    $changeDecimal = $tendered->subtract($applied)->toDecimal();
                }

                $this->orders->applyPaymentDelta($order->id, $applied->toDecimal());

                $now = $this->time->now();
                $code = $this->sequences->next('PAYMENT', 'PAY', $now);

                $payment = Payment::query()->create([
                    'code' => $code,
                    'order_id' => $order->id,
                    'customer_id' => $order->customerId,
                    'direction' => PaymentDirection::IN->value,
                    'purpose' => PaymentPurpose::ORDER_PAYMENT->value,
                    'payment_method_code' => strtoupper($methodCode),
                    'status' => PaymentStatus::SUCCEEDED->value,
                    'amount' => $applied->toDecimal(),
                    'tendered_amount' => $tenderedDecimal,
                    'change_amount' => $changeDecimal,
                    'reference_no' => $referenceNo !== null && trim($referenceNo) !== '' ? trim($referenceNo) : null,
                    'idempotency_key' => $idempotencyKey,
                    'note' => $note,
                    'paid_at' => $now,
                    'business_date' => $businessDate ?? $this->time->businessDate($now),
                    'recorded_by_admin_id' => $actorAdminId,
                ]);

                $this->audit->record(
                    module: 'Payment',
                    action: 'payment.recorded',
                    auditableType: 'PAYMENT',
                    auditableId: $payment->id,
                    new: [
                        'order_id' => $order->id,
                        'method' => $payment->payment_method_code,
                        'amount' => $payment->amount,
                    ],
                    actor: [
                        'type' => $actorAdminId !== null ? AuditLogger::ACTOR_ADMIN : AuditLogger::ACTOR_SYSTEM,
                        'id' => $actorAdminId,
                    ],
                );

                return $payment;
            });
        } catch (UniqueConstraintViolationException $e) {
            // The same payment was submitted twice at once: the loser hit the unique idempotency key
            // after the winner committed. Report the winner's payment instead of failing.
            $existing = $idempotencyKey !== null
                ? Payment::query()->with('gatewayTransaction')->where('idempotency_key', $idempotencyKey)->first()
                : null;
            if ($existing === null) {
                throw $e;
            }

            return $this->toPaymentData($existing);
        }

        Event::dispatch(new PaymentSucceeded(
            paymentId: $payment->id,
            paymentCode: $payment->code,
            orderId: $payment->order_id,
            amount: $payment->amount,
            methodCode: $payment->payment_method_code,
        ));

        return $this->toPaymentData($payment);
    }

    public function createPendingGatewayPayment(
        int $orderId,
        string $gatewayCode,
        string $returnUrl,
        string $ipnUrl,
        ?string $idempotencyKey = null,
    ): PaymentData {
        if ($idempotencyKey !== null) {
            $existing = Payment::query()->with('gatewayTransaction')->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $this->toPaymentData($existing);
            }
        }

        $gateway = $this->gateways->resolve($gatewayCode);

        $payment = $this->db->transaction(function () use ($orderId, $gateway, $returnUrl, $ipnUrl, $idempotencyKey): Payment {
            $order = $this->orders->lockOrder($orderId);

            if ($order->status->isTerminal()) {
                throw new BusinessException('Đơn hàng đã kết thúc, không thể tạo thanh toán.', 'payment.order_terminal');
            }

            $outstanding = Money::fromDecimal($order->outstandingAmount());
            if ($outstanding->amount() <= 0) {
                throw new BusinessException('Đơn hàng đã được thanh toán đủ.', 'payment.already_paid');
            }

            // Cancel any previous pending gateway attempt on this order.
            $pendingIds = Payment::query()
                ->where('order_id', $order->id)
                ->where('status', PaymentStatus::PENDING->value)
                ->pluck('id');

            if ($pendingIds->isNotEmpty()) {
                Payment::query()->whereIn('id', $pendingIds)->update(['status' => PaymentStatus::CANCELLED->value]);
                PaymentGatewayTransaction::query()
                    ->whereIn('payment_id', $pendingIds)
                    ->where('status', GatewayTransactionStatus::PENDING->value)
                    ->update(['status' => GatewayTransactionStatus::CANCELLED->value]);
            }

            $now = $this->time->now();
            $code = $this->sequences->next('PAYMENT', 'PAY', $now);
            $merchantRef = $code.'-'.substr(bin2hex(random_bytes(4)), 0, 8);

            $gatewayResult = $gateway->createPayment(
                merchantRef: $merchantRef,
                amount: $outstanding->amount(),
                orderCode: $order->code,
                returnUrl: $returnUrl,
                ipnUrl: $ipnUrl,
            );

            $payment = Payment::query()->create([
                'code' => $code,
                'order_id' => $order->id,
                'customer_id' => $order->customerId,
                'direction' => PaymentDirection::IN->value,
                'purpose' => PaymentPurpose::ORDER_PAYMENT->value,
                'payment_method_code' => strtoupper($gateway->code()),
                'status' => PaymentStatus::PENDING->value,
                'amount' => $outstanding->toDecimal(),
                'idempotency_key' => $idempotencyKey,
                'expires_at' => $order->paymentExpiresAt ?? $now->addMinutes(15),
            ]);

            PaymentGatewayTransaction::query()->create([
                'payment_id' => $payment->id,
                'gateway' => strtoupper($gateway->code()),
                'request_type' => 'CREATE',
                'merchant_ref' => $gatewayResult->merchantRef,
                'gateway_trans_id' => $gatewayResult->gatewayTransId,
                'amount' => $outstanding->toDecimal(),
                'status' => GatewayTransactionStatus::PENDING->value,
                'pay_url' => $gatewayResult->payUrl,
                'request_payload' => $gatewayResult->requestPayload,
                'response_payload' => $gatewayResult->responsePayload,
            ]);

            return $payment;
        });

        $payment->load('gatewayTransaction');

        return $this->toPaymentData($payment);
    }

    public function availableGatewayCodes(): array
    {
        return $this->gateways->availableCodes();
    }

    public function recordDebtRepaymentPayment(
        int $customerId,
        string $methodCode,
        string $amount,
        ?string $referenceNo = null,
        ?string $idempotencyKey = null,
        ?int $actorAdminId = null,
        ?string $note = null,
        ?string $businessDate = null,
    ): PaymentData {
        if ($idempotencyKey !== null) {
            $existing = Payment::query()->with('gatewayTransaction')->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $this->toPaymentData($existing);
            }
        }

        $payment = $this->db->transaction(function () use (
            $customerId,
            $methodCode,
            $amount,
            $referenceNo,
            $idempotencyKey,
            $actorAdminId,
            $note,
            $businessDate,
        ): Payment {
            $money = Money::fromDecimal($amount);
            if ($money->amount() <= 0) {
                throw new BusinessException('Số tiền thu nợ phải lớn hơn 0.', 'payment.invalid_amount');
            }

            $now = $this->time->now();
            $code = $this->sequences->next('PAYMENT', 'PAY', $now);

            return Payment::query()->create([
                'code' => $code,
                'order_id' => null,
                'customer_id' => $customerId,
                'direction' => PaymentDirection::IN->value,
                'purpose' => PaymentPurpose::DEBT_REPAYMENT->value,
                'payment_method_code' => strtoupper($methodCode),
                'status' => PaymentStatus::SUCCEEDED->value,
                'amount' => $money->toDecimal(),
                'reference_no' => $referenceNo !== null && trim($referenceNo) !== '' ? trim($referenceNo) : null,
                'idempotency_key' => $idempotencyKey,
                'note' => $note,
                'paid_at' => $now,
                'business_date' => $businessDate ?? $this->time->businessDate($now),
                'recorded_by_admin_id' => $actorAdminId,
            ]);
        });

        Event::dispatch(new PaymentSucceeded(
            paymentId: $payment->id,
            paymentCode: $payment->code,
            orderId: null,
            amount: $payment->amount,
            methodCode: $payment->payment_method_code,
        ));

        return $this->toPaymentData($payment);
    }

    public function createRefundObligation(
        int $orderId,
        int $customerId,
        string $amount,
        RefundReasonType $reasonType,
        ?string $reason = null,
        ?int $actorAdminId = null,
    ): RefundData {
        $refund = $this->db->transaction(function () use ($orderId, $customerId, $amount, $reasonType, $reason, $actorAdminId): Refund {
            $money = Money::fromDecimal($amount);
            if ($money->amount() <= 0) {
                throw new BusinessException('Số tiền hoàn phải lớn hơn 0.', 'refund.invalid_amount');
            }

            $now = $this->time->now();
            $code = $this->sequences->next('REFUND', 'RF', $now);

            return Refund::query()->create([
                'code' => $code,
                'order_id' => $orderId,
                'customer_id' => $customerId,
                'reason_type' => $reasonType->value,
                'reason' => $reason,
                'amount' => $money->toDecimal(),
                'refunded_amount' => '0.00',
                'status' => RefundStatus::PENDING->value,
                'created_by_admin_id' => $actorAdminId,
            ]);
        });

        Event::dispatch(new RefundCreated($refund->id, $refund->code, $refund->order_id, $refund->amount));

        return $this->toRefundData($refund);
    }

    public function recordRefundPayout(
        int $refundId,
        string $methodCode,
        string $amount,
        ?string $referenceNo = null,
        ?string $idempotencyKey = null,
        ?int $actorAdminId = null,
        ?string $note = null,
    ): PaymentData {
        if ($idempotencyKey !== null) {
            $existing = Payment::query()->with('gatewayTransaction')->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $this->toPaymentData($existing);
            }
        }

        $completedRefund = null;

        $payment = $this->db->transaction(function () use (
            $refundId,
            $methodCode,
            $amount,
            $referenceNo,
            $idempotencyKey,
            $actorAdminId,
            $note,
            &$completedRefund,
        ): Payment {
            $refund = Refund::query()->lockForUpdate()->findOrFail($refundId);
            if ($refund->status !== RefundStatus::PENDING) {
                throw new BusinessException('Yêu cầu hoàn tiền không ở trạng thái chờ chi.', 'refund.not_pending');
            }

            $payout = Money::fromDecimal($amount);
            if ($payout->amount() <= 0) {
                throw new BusinessException('Số tiền chi hoàn phải lớn hơn 0.', 'refund.invalid_amount');
            }

            $remaining = Money::fromDecimal($refund->amount)->subtract(Money::fromDecimal($refund->refunded_amount));
            if ($payout->greaterThan($remaining)) {
                throw new BusinessException('Số tiền chi hoàn vượt quá số tiền còn phải hoàn.', 'refund.exceeds_remaining');
            }

            $this->orders->applyRefundDelta($refund->order_id, $payout->toDecimal());

            $now = $this->time->now();
            $code = $this->sequences->next('PAYMENT', 'PAY', $now);

            $payment = Payment::query()->create([
                'code' => $code,
                'order_id' => $refund->order_id,
                'customer_id' => $refund->customer_id,
                'refund_id' => $refund->id,
                'direction' => PaymentDirection::OUT->value,
                'purpose' => PaymentPurpose::REFUND->value,
                'payment_method_code' => strtoupper($methodCode),
                'status' => PaymentStatus::SUCCEEDED->value,
                'amount' => $payout->toDecimal(),
                'reference_no' => $referenceNo !== null && trim($referenceNo) !== '' ? trim($referenceNo) : null,
                'idempotency_key' => $idempotencyKey,
                'note' => $note,
                'paid_at' => $now,
                'business_date' => $this->time->businessDate($now),
                'recorded_by_admin_id' => $actorAdminId,
            ]);

            $newRefunded = Money::fromDecimal($refund->refunded_amount)->add($payout);
            $refund->refunded_amount = $newRefunded->toDecimal();
            if ($newRefunded->compareTo(Money::fromDecimal($refund->amount)) >= 0) {
                $refund->status = RefundStatus::COMPLETED;
                $refund->completed_at = $now;
                $completedRefund = $refund;
            }
            $refund->save();

            return $payment;
        });

        if ($completedRefund instanceof Refund) {
            Event::dispatch(new RefundCompleted(
                $completedRefund->id,
                $completedRefund->code,
                $completedRefund->order_id,
                $completedRefund->refunded_amount,
            ));
        }

        return $this->toPaymentData($payment);
    }

    /**
     * @param  array{q?: string|null, method?: string|null, purpose?: string|null, status?: string|null, order_id?: int|null, customer_id?: int|null}  $filters
     * @return list<PaymentData>
     */
    public function listPayments(array $filters = [], int $limit = 100): array
    {
        $query = Payment::query()->with('gatewayTransaction')->orderByDesc('id');

        if (isset($filters['q']) && trim($filters['q']) !== '') {
            $q = '%'.trim($filters['q']).'%';
            $query->where(function ($sub) use ($q): void {
                $sub->where('code', 'like', $q)
                    ->orWhere('reference_no', 'like', $q);
            });
        }

        if (isset($filters['method']) && $filters['method'] !== '') {
            $query->where('payment_method_code', $filters['method']);
        }

        if (isset($filters['purpose']) && $filters['purpose'] !== '') {
            $query->where('purpose', $filters['purpose']);
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['order_id'])) {
            $query->where('order_id', $filters['order_id']);
        }

        if (isset($filters['customer_id'])) {
            $query->where('customer_id', $filters['customer_id']);
        }

        return $query->limit($limit)->get()->map(fn (Payment $p): PaymentData => $this->toPaymentData($p))->values()->all();
    }

    /**
     * @param  array{order_id?: int|null, status?: string|null}  $filters
     * @return list<RefundData>
     */
    public function listRefunds(array $filters = [], int $limit = 100): array
    {
        $query = Refund::query()->orderByDesc('id');

        if (isset($filters['order_id'])) {
            $query->where('order_id', $filters['order_id']);
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        return $query->limit($limit)->get()->map(fn (Refund $r): RefundData => $this->toRefundData($r))->values()->all();
    }

    public function findPayment(int $paymentId): ?PaymentData
    {
        $payment = Payment::query()->with('gatewayTransaction')->find($paymentId);

        return $payment !== null ? $this->toPaymentData($payment) : null;
    }

    private function toPaymentData(Payment $payment): PaymentData
    {
        $gw = $payment->relationLoaded('gatewayTransaction') ? $payment->gatewayTransaction : null;

        return new PaymentData(
            id: $payment->id,
            code: $payment->code,
            orderId: $payment->order_id,
            customerId: $payment->customer_id,
            refundId: $payment->refund_id,
            direction: $payment->direction,
            purpose: $payment->purpose,
            paymentMethodCode: $payment->payment_method_code,
            status: $payment->status,
            amount: $payment->amount,
            tenderedAmount: $payment->tendered_amount,
            changeAmount: $payment->change_amount,
            referenceNo: $payment->reference_no,
            note: $payment->note,
            paidAt: $payment->paid_at,
            businessDate: $payment->business_date,
            expiresAt: $payment->expires_at,
            gatewayTransaction: $gw !== null ? new PaymentGatewayTransactionData(
                id: $gw->id,
                paymentId: $gw->payment_id,
                gateway: $gw->gateway,
                requestType: $gw->request_type,
                merchantRef: $gw->merchant_ref,
                gatewayTransId: $gw->gateway_trans_id,
                amount: $gw->amount,
                status: $gw->status,
                payUrl: $gw->pay_url,
            ) : null,
        );
    }

    private function toRefundData(Refund $refund): RefundData
    {
        return new RefundData(
            id: $refund->id,
            code: $refund->code,
            orderId: $refund->order_id,
            customerId: $refund->customer_id,
            reasonType: $refund->reason_type,
            reason: $refund->reason,
            amount: $refund->amount,
            refundedAmount: $refund->refunded_amount,
            status: $refund->status,
            completedAt: $refund->completed_at,
        );
    }
}
