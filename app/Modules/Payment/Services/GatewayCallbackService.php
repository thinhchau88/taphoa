<?php

declare(strict_types=1);

namespace App\Modules\Payment\Services;

use App\Modules\Order\Contracts\OrderPort;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Payment\Contracts\GatewayCallbackHandler;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\Payment\DTOs\GatewayCallbackResult;
use App\Modules\Payment\Enums\GatewayCallbackStatus;
use App\Modules\Payment\Enums\GatewayTransactionStatus;
use App\Modules\Payment\Enums\PaymentStatus;
use App\Modules\Payment\Enums\RefundReasonType;
use App\Modules\Payment\Events\PaymentFailed;
use App\Modules\Payment\Events\PaymentSucceeded;
use App\Modules\Payment\Gateways\GatewayRegistry;
use App\Modules\Payment\Models\Payment;
use App\Modules\Payment\Models\PaymentGatewayCallback;
use App\Modules\Payment\Models\PaymentGatewayTransaction;
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Event;

final class GatewayCallbackService implements GatewayCallbackHandler
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly BusinessTime $time,
        private readonly GatewayRegistry $gateways,
        private readonly OrderPort $orders,
        private readonly PaymentProcessor $payments,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(string $gatewayCode, array $payload, string $signature): GatewayCallbackResult
    {
        $code = strtoupper($gatewayCode);
        $gateway = $this->gateways->resolve($code);

        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $payloadHash = hash('sha256', $encoded.'|'.$signature);

        $existing = PaymentGatewayCallback::query()
            ->where('gateway', $code)
            ->where('payload_hash', $payloadHash)
            ->first();

        if ($existing !== null) {
            return new GatewayCallbackResult(
                status: GatewayCallbackStatus::DUPLICATE,
                acknowledged: true,
                message: 'Callback trùng lặp đã được ghi nhận trước đó.',
            );
        }

        $parsed = $gateway->parseCallback($payload, $signature);
        $signatureValid = $gateway->verifyCallback($payload, $signature);

        $callback = PaymentGatewayCallback::query()->create([
            'gateway' => $code,
            'merchant_ref' => $parsed->merchantRef !== '' ? $parsed->merchantRef : null,
            'payload_hash' => $payloadHash,
            'status' => GatewayCallbackStatus::RECEIVED->value,
            'signature_valid' => $signatureValid,
            'raw_payload' => $payload,
        ]);

        if (! $signatureValid) {
            $callback->status = GatewayCallbackStatus::REJECTED;
            $callback->error_message = 'Chữ ký callback không hợp lệ.';
            $callback->save();

            return new GatewayCallbackResult(
                status: GatewayCallbackStatus::REJECTED,
                acknowledged: false,
                message: 'Chữ ký không hợp lệ.',
            );
        }

        if ($parsed->merchantRef === '') {
            $callback->status = GatewayCallbackStatus::REJECTED;
            $callback->error_message = 'Thiếu merchant_ref.';
            $callback->save();

            return new GatewayCallbackResult(
                status: GatewayCallbackStatus::REJECTED,
                acknowledged: false,
                message: 'Thiếu mã tham chiếu giao dịch.',
            );
        }

        $gwTxLookup = PaymentGatewayTransaction::query()->where('merchant_ref', $parsed->merchantRef)->first();
        if ($gwTxLookup === null) {
            $callback->status = GatewayCallbackStatus::REJECTED;
            $callback->error_message = 'Không tìm thấy giao dịch cổng thanh toán.';
            $callback->save();

            return new GatewayCallbackResult(
                status: GatewayCallbackStatus::REJECTED,
                acknowledged: false,
                message: 'Không tìm thấy giao dịch.',
            );
        }

        $dispatchedEvent = null;

        $result = $this->db->transaction(function () use ($gwTxLookup, $parsed, $callback, &$dispatchedEvent): GatewayCallbackResult {
            $gwTx = PaymentGatewayTransaction::query()->lockForUpdate()->findOrFail($gwTxLookup->id);
            $payment = Payment::query()->lockForUpdate()->findOrFail($gwTx->payment_id);

            if ($payment->order_id === null) {
                $callback->status = GatewayCallbackStatus::REJECTED;
                $callback->error_message = 'Thanh toán không gắn với đơn hàng.';
                $callback->save();

                return new GatewayCallbackResult(GatewayCallbackStatus::REJECTED, false, $payment->id);
            }

            $order = $this->orders->lockOrder($payment->order_id);

            if ($payment->status !== PaymentStatus::PENDING) {
                $callback->status = GatewayCallbackStatus::DUPLICATE;
                $callback->processed_at = $this->time->now();
                $callback->save();

                return new GatewayCallbackResult(
                    status: GatewayCallbackStatus::DUPLICATE,
                    acknowledged: true,
                    paymentId: $payment->id,
                    orderId: $order->id,
                    message: 'Thanh toán đã được xử lý trước đó.',
                );
            }

            $expectedAmount = Money::fromDecimal($payment->amount);
            $callbackAmount = Money::fromDecimal($parsed->amount);

            if (! $expectedAmount->equals($callbackAmount)) {
                $callback->status = GatewayCallbackStatus::REJECTED;
                $callback->error_message = "Sai lệch số tiền: kỳ vọng {$expectedAmount->toDecimal()}, nhận {$callbackAmount->toDecimal()}.";
                $callback->save();

                return new GatewayCallbackResult(
                    status: GatewayCallbackStatus::REJECTED,
                    acknowledged: false,
                    paymentId: $payment->id,
                    orderId: $order->id,
                    message: $callback->error_message,
                );
            }

            $now = $this->time->now();

            if ($parsed->succeeded) {
                $payment->status = PaymentStatus::SUCCEEDED;
                $payment->paid_at = $now;
                $payment->business_date = $this->time->businessDate($now);
                $payment->reference_no = $parsed->gatewayTransId ?? $parsed->merchantRef;
                $payment->save();

                $gwTx->status = GatewayTransactionStatus::SUCCEEDED->value;
                $gwTx->gateway_trans_id = $parsed->gatewayTransId;
                $gwTx->response_payload = $parsed->rawPayload;
                $gwTx->save();

                $this->orders->applyPaymentDelta($order->id, $payment->amount);

                if ($order->status === OrderStatus::CANCELLED) {
                    $this->payments->createRefundObligation(
                        orderId: $order->id,
                        customerId: $order->customerId,
                        amount: $payment->amount,
                        reasonType: RefundReasonType::OVERPAYMENT,
                        reason: 'Thanh toán cổng trực tuyến đến sau khi đơn hàng đã hủy.',
                    );
                }

                $dispatchedEvent = new PaymentSucceeded(
                    paymentId: $payment->id,
                    paymentCode: $payment->code,
                    orderId: $order->id,
                    amount: $payment->amount,
                    methodCode: $payment->payment_method_code,
                );
            } else {
                $payment->status = PaymentStatus::FAILED;
                $payment->save();

                $gwTx->status = GatewayTransactionStatus::FAILED->value;
                $gwTx->gateway_trans_id = $parsed->gatewayTransId;
                $gwTx->response_payload = $parsed->rawPayload;
                $gwTx->save();

                $this->orders->markPaymentFailed($order->id);

                $dispatchedEvent = new PaymentFailed(
                    paymentId: $payment->id,
                    paymentCode: $payment->code,
                    orderId: $order->id,
                    methodCode: $payment->payment_method_code,
                );
            }

            $callback->status = GatewayCallbackStatus::PROCESSED;
            $callback->processed_at = $now;
            $callback->save();

            return new GatewayCallbackResult(
                status: GatewayCallbackStatus::PROCESSED,
                acknowledged: true,
                paymentId: $payment->id,
                orderId: $order->id,
            );
        });

        if ($dispatchedEvent !== null) {
            Event::dispatch($dispatchedEvent);
        }

        return $result;
    }
}
