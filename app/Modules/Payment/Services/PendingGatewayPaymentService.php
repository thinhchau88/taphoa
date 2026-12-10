<?php

declare(strict_types=1);

namespace App\Modules\Payment\Services;

use App\Modules\Order\Contracts\OrderDirectory;
use App\Modules\Order\Contracts\OrderPort;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Payment\Contracts\GatewayCallbackHandler;
use App\Modules\Payment\Contracts\PendingGatewayPayments;
use App\Modules\Payment\DTOs\GatewayQueryResult;
use App\Modules\Payment\Enums\GatewayCallbackStatus;
use App\Modules\Payment\Enums\GatewayOutcome;
use App\Modules\Payment\Enums\PaymentStatus;
use App\Modules\Payment\Gateways\GatewayRegistry;
use App\Modules\Payment\Models\Payment;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Throwable;

final class PendingGatewayPaymentService implements PendingGatewayPayments
{
    public function __construct(
        private readonly BusinessTime $time,
        private readonly GatewayRegistry $gateways,
        private readonly GatewayCallbackHandler $handler,
        private readonly OrderDirectory $orderDirectory,
        private readonly OrderPort $orders,
    ) {}

    public function queryPending(): array
    {
        $stats = ['checked' => 0, 'paid' => 0, 'failed' => 0, 'still_pending' => 0, 'errors' => 0];

        foreach ($this->pending()->where('expires_at', '>', $this->time->now())->get() as $payment) {
            $stats['checked']++;
            $outcome = $this->queryAndApply($payment);
            match ($outcome) {
                GatewayOutcome::SUCCESS => $stats['paid']++,
                GatewayOutcome::FAILURE, GatewayOutcome::EXPIRED => $stats['failed']++,
                GatewayOutcome::PENDING => $stats['still_pending']++,
                null => $stats['errors']++,
            };
        }

        return $stats;
    }

    public function expirePending(): array
    {
        $stats = ['checked' => 0, 'paid' => 0, 'expired' => 0, 'orders_cancelled' => 0, 'errors' => 0];

        foreach ($this->pending()->where('expires_at', '<=', $this->time->now())->get() as $payment) {
            $stats['checked']++;

            // Last look at the provider: the customer may have paid just before the deadline.
            // If the provider cannot be reached the payment stays PENDING and is retried next run.
            $outcome = $this->queryAndApply($payment);
            if ($outcome === null) {
                $stats['errors']++;

                continue;
            }
            if ($outcome === GatewayOutcome::SUCCESS) {
                $stats['paid']++;

                continue;
            }

            if ($outcome === GatewayOutcome::PENDING) {
                $merchantRef = (string) $payment->gatewayTransaction?->merchant_ref;
                $this->handler->applyQueryResult($payment->payment_method_code, $merchantRef, new GatewayQueryResult(GatewayOutcome::EXPIRED, null, null, ['reason' => 'expired_by_merchant']));
            }
            $stats['expired']++;

            if ($payment->order_id !== null && $this->cancelUnpaidOrder($payment->order_id)) {
                $stats['orders_cancelled']++;
            }
        }

        return $stats;
    }

    /**
     * @return Builder<Payment>
     */
    private function pending(): Builder
    {
        return Payment::query()
            ->with('gatewayTransaction')
            ->where('status', PaymentStatus::PENDING->value)
            ->whereIn('payment_method_code', $this->gateways->codes())
            ->whereHas('gatewayTransaction')
            ->orderBy('id')
            ->limit(200);
    }

    /** Returns null when the provider could not be queried. */
    private function queryAndApply(Payment $payment): ?GatewayOutcome
    {
        $merchantRef = (string) $payment->gatewayTransaction?->merchant_ref;

        try {
            $gateway = $this->gateways->resolve($payment->payment_method_code);
            $result = $gateway->queryTransaction($merchantRef);
            $applied = $this->handler->applyQueryResult($payment->payment_method_code, $merchantRef, $result);
        } catch (Throwable $e) {
            Log::channel('payments')->warning('Pending payment query failed', ['payment_id' => $payment->id, 'reason' => $e::class]);

            return null;
        }

        // A mismatching amount is rejected and stays PENDING: report it as still pending.
        return $applied->status === GatewayCallbackStatus::REJECTED ? GatewayOutcome::PENDING : $result->outcome;
    }

    private function cancelUnpaidOrder(int $orderId): bool
    {
        $order = $this->orderDirectory->find($orderId);
        if ($order === null || $order->status !== OrderStatus::PENDING || ! Money::fromDecimal($order->paidAmount)->isZero()) {
            return false;
        }

        try {
            $this->orders->cancelOrder($orderId, 'Hết hạn thanh toán trực tuyến.', AuditLogger::ACTOR_SYSTEM);

            return true;
        } catch (BusinessException $e) {
            Log::channel('payments')->warning('Could not cancel unpaid order', ['order_id' => $orderId, 'reason' => $e->getMessage()]);

            return false;
        }
    }
}
