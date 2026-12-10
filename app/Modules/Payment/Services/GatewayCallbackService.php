<?php

declare(strict_types=1);

namespace App\Modules\Payment\Services;

use App\Modules\Order\Contracts\OrderPort;
use App\Modules\Payment\Contracts\GatewayCallbackHandler;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\Payment\DTOs\GatewayCallbackResult;
use App\Modules\Payment\DTOs\GatewayQueryResult;
use App\Modules\Payment\Enums\GatewayCallbackStatus;
use App\Modules\Payment\Enums\GatewayOutcome;
use App\Modules\Payment\Enums\GatewayTransactionStatus;
use App\Modules\Payment\Enums\PaymentStatus;
use App\Modules\Payment\Enums\RefundReasonType;
use App\Modules\Payment\Events\PaymentFailed;
use App\Modules\Payment\Events\PaymentSucceeded;
use App\Modules\Payment\Gateways\GatewayRegistry;
use App\Modules\Payment\Models\Payment;
use App\Modules\Payment\Models\PaymentGatewayCallback;
use App\Modules\Payment\Models\PaymentGatewayTransaction;
use App\Shared\Audit\AuditLogger;
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

/**
 * The only place where an online payment changes state. Used by provider callbacks (IPN), by
 * status queries and by the expiry job, so all three follow the same rules (docs/payment-lifecycle.md §4).
 */
final class GatewayCallbackService implements GatewayCallbackHandler
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly BusinessTime $time,
        private readonly GatewayRegistry $gateways,
        private readonly OrderPort $orders,
        private readonly PaymentProcessor $payments,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(string $gatewayCode, array $payload): GatewayCallbackResult
    {
        $code = strtoupper($gatewayCode);
        $gateway = $this->gateways->resolve($code);

        $payloadHash = hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}');
        $signatureValid = $gateway->verifyCallback($payload);
        $parsed = $gateway->parseCallback($payload);

        $callback = $this->recordCallback($code, $payloadHash, $parsed->merchantRef, $signatureValid, $payload);
        if ($callback === null) {
            return new GatewayCallbackResult(GatewayCallbackStatus::DUPLICATE, true, message: 'Callback đã được ghi nhận trước đó.');
        }

        // The same payload seen again: acknowledge what was already decided; only a callback that
        // crashed half-way (still RECEIVED) is processed again.
        if ($callback->status !== GatewayCallbackStatus::RECEIVED) {
            return $callback->status === GatewayCallbackStatus::REJECTED
                ? new GatewayCallbackResult(GatewayCallbackStatus::REJECTED, false, message: $callback->error_message)
                : new GatewayCallbackResult(GatewayCallbackStatus::DUPLICATE, true, message: 'Callback đã được xử lý trước đó.');
        }

        if (! $signatureValid) {
            Log::channel('payments')->warning('Callback rejected: invalid signature', ['gateway' => $code, 'merchant_ref' => $parsed->merchantRef]);

            return $this->reject($callback, 'Chữ ký callback không hợp lệ.');
        }

        if ($parsed->merchantRef === '') {
            return $this->reject($callback, 'Thiếu mã tham chiếu giao dịch.');
        }

        return $this->settle(
            $code,
            $parsed->merchantRef,
            $parsed->outcome,
            $parsed->amount,
            $parsed->gatewayTransId,
            $parsed->rawPayload,
            $callback,
        );
    }

    public function applyQueryResult(string $gatewayCode, string $merchantRef, GatewayQueryResult $result): GatewayCallbackResult
    {
        return $this->settle(
            strtoupper($gatewayCode),
            $merchantRef,
            $result->outcome,
            $result->amount,
            $result->gatewayTransId,
            $result->rawResponse,
            null,
        );
    }

    /**
     * Insert the callback row. Returns the existing row when this payload was seen before, and
     * null when a concurrent request inserted it first (unique index gateway + payload_hash).
     *
     * @param  array<string, mixed>  $payload
     */
    private function recordCallback(string $code, string $hash, string $merchantRef, bool $signatureValid, array $payload): ?PaymentGatewayCallback
    {
        $existing = PaymentGatewayCallback::query()->where('gateway', $code)->where('payload_hash', $hash)->first();
        if ($existing !== null) {
            return $existing;
        }

        try {
            return PaymentGatewayCallback::query()->create([
                'gateway' => $code,
                'merchant_ref' => $merchantRef !== '' ? substr($merchantRef, 0, 80) : null,
                'payload_hash' => $hash,
                'status' => GatewayCallbackStatus::RECEIVED->value,
                'signature_valid' => $signatureValid,
                'raw_payload' => $payload,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    private function reject(?PaymentGatewayCallback $callback, string $message, ?int $paymentId = null, ?int $orderId = null): GatewayCallbackResult
    {
        if ($callback !== null) {
            $callback->status = GatewayCallbackStatus::REJECTED;
            $callback->error_message = substr($message, 0, 500);
            $callback->save();
        }

        return new GatewayCallbackResult(GatewayCallbackStatus::REJECTED, false, $paymentId, $orderId, $message);
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function settle(
        string $code,
        string $merchantRef,
        GatewayOutcome $outcome,
        ?string $amount,
        ?string $gatewayTransId,
        array $raw,
        ?PaymentGatewayCallback $callback,
    ): GatewayCallbackResult {
        $lookup = PaymentGatewayTransaction::query()->where('gateway', $code)->where('merchant_ref', $merchantRef)->first();
        if ($lookup === null) {
            Log::channel('payments')->warning('Gateway reference not found', ['gateway' => $code, 'merchant_ref' => $merchantRef]);

            return $this->reject($callback, 'Không tìm thấy giao dịch.');
        }

        $event = null;

        $result = $this->db->transaction(function () use ($lookup, $outcome, $amount, $gatewayTransId, $raw, $callback, $code, &$event): GatewayCallbackResult {
            $payment = Payment::query()->lockForUpdate()->findOrFail($lookup->payment_id);
            $gwTx = PaymentGatewayTransaction::query()->lockForUpdate()->findOrFail($lookup->id);

            if ($payment->order_id === null) {
                return $this->reject($callback, 'Thanh toán không gắn với đơn hàng.', $payment->id);
            }

            $order = $this->orders->lockOrder($payment->order_id);
            $now = $this->time->now();

            $done = function (GatewayCallbackStatus $status, string $message = '') use ($callback, $payment, $order, $now): GatewayCallbackResult {
                if ($callback !== null) {
                    $callback->status = $status;
                    $callback->processed_at = $now;
                    $callback->save();
                }

                return new GatewayCallbackResult($status, true, $payment->id, $order->id, $message !== '' ? $message : null);
            };

            if ($outcome === GatewayOutcome::PENDING) {
                return $done(GatewayCallbackStatus::PROCESSED, 'Giao dịch vẫn đang xử lý.');
            }

            $alreadyPaid = $payment->status === PaymentStatus::SUCCEEDED;
            if ($alreadyPaid || ($payment->status !== PaymentStatus::PENDING && $outcome !== GatewayOutcome::SUCCESS)) {
                return $done(GatewayCallbackStatus::DUPLICATE, 'Thanh toán đã được xử lý trước đó.');
            }

            if ($outcome === GatewayOutcome::SUCCESS) {
                // Amount comes from our own record, never from the browser. Query results may omit it.
                if ($amount !== null && ! Money::fromDecimal($payment->amount)->equals(Money::fromDecimal($amount))) {
                    Log::channel('payments')->error('Amount mismatch: needs manual review', [
                        'gateway' => $code, 'merchant_ref' => $gwTx->merchant_ref, 'expected' => $payment->amount, 'received' => $amount,
                    ]);

                    return $this->reject($callback, "Sai lệch số tiền: kỳ vọng {$payment->amount}, nhận {$amount}. Cần đối soát thủ công.", $payment->id, $order->id);
                }

                $wasPending = $payment->status === PaymentStatus::PENDING;
                $outstanding = Money::fromDecimal($order->outstandingAmount());
                $paidAmount = Money::fromDecimal($payment->amount);
                $excess = $order->status->isTerminal() ? $paidAmount : ($paidAmount->amount() > $outstanding->amount() ? $paidAmount->subtract($outstanding) : Money::zero());

                $payment->status = PaymentStatus::SUCCEEDED;
                $payment->paid_at = $now;
                $payment->business_date = $this->time->businessDate($now);
                $payment->reference_no = $gatewayTransId ?? $gwTx->merchant_ref;
                $payment->save();

                $gwTx->status = GatewayTransactionStatus::SUCCEEDED->value;
                $gwTx->gateway_trans_id = $gatewayTransId ?? $gwTx->gateway_trans_id;
                $gwTx->response_payload = $raw;
                $gwTx->save();

                $this->orders->applyPaymentDelta($order->id, $payment->amount);

                if ($excess->amount() > 0) {
                    $this->payments->createRefundObligation(
                        orderId: $order->id,
                        customerId: $order->customerId,
                        amount: $excess->toDecimal(),
                        reasonType: RefundReasonType::OVERPAYMENT,
                        reason: $order->status->isTerminal()
                            ? 'Thanh toán cổng trực tuyến đến sau khi đơn hàng đã kết thúc.'
                            : 'Thanh toán cổng trực tuyến vượt số tiền còn phải trả.',
                    );
                }

                $this->audit->record(
                    module: 'Payment',
                    action: $wasPending ? 'payment.gateway_succeeded' : 'payment.gateway_late_succeeded',
                    auditableType: 'PAYMENT',
                    auditableId: $payment->id,
                    new: ['gateway' => $code, 'merchant_ref' => $gwTx->merchant_ref, 'amount' => $payment->amount, 'excess' => $excess->toDecimal()],
                    actor: ['type' => AuditLogger::ACTOR_SYSTEM, 'id' => null],
                );

                $event = new PaymentSucceeded(
                    paymentId: $payment->id,
                    paymentCode: $payment->code,
                    orderId: $order->id,
                    amount: $payment->amount,
                    methodCode: $payment->payment_method_code,
                );
            } else {
                $expired = $outcome === GatewayOutcome::EXPIRED;
                $payment->status = $expired ? PaymentStatus::EXPIRED : PaymentStatus::FAILED;
                $payment->save();

                $gwTx->status = ($expired ? GatewayTransactionStatus::EXPIRED : GatewayTransactionStatus::FAILED)->value;
                $gwTx->gateway_trans_id = $gatewayTransId ?? $gwTx->gateway_trans_id;
                $gwTx->response_payload = $raw;
                $gwTx->save();

                $this->orders->markPaymentFailed($order->id);

                $event = new PaymentFailed(
                    paymentId: $payment->id,
                    paymentCode: $payment->code,
                    orderId: $order->id,
                    methodCode: $payment->payment_method_code,
                );
            }

            return $done(GatewayCallbackStatus::PROCESSED);
        });

        if ($event !== null) {
            Event::dispatch($event);
        }

        return $result;
    }
}
