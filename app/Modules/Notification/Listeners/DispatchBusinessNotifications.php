<?php

declare(strict_types=1);

namespace App\Modules\Notification\Listeners;

use App\Modules\Credit\Events\DebtRepaymentRecorded;
use App\Modules\Notification\Contracts\Notifier;
use App\Modules\Notification\DTOs\NotificationMessage;
use App\Modules\Notification\Services\BusinessNotificationBuilder;
use App\Modules\Order\Events\OrderCancelled;
use App\Modules\Order\Events\OrderPaid;
use App\Modules\Order\Events\OrderPlaced;
use App\Modules\Order\Events\OrderStatusChanged;
use App\Modules\Payment\Events\PaymentFailed;
use App\Modules\Payment\Events\PaymentSucceeded;
use App\Modules\Payment\Events\RefundCreated;
use Closure;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Queued, after-commit listener for every business event that produces notifications.
 * It can never break the business flow: every failure is logged and swallowed.
 */
final class DispatchBusinessNotifications implements ShouldQueue
{
    use InteractsWithQueue;

    public bool $afterCommit = true;

    public int $tries = 3;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function __construct(
        private readonly BusinessNotificationBuilder $builder,
        private readonly Notifier $notifier,
    ) {}

    public function onOrderPlaced(OrderPlaced $event): void
    {
        $this->run(fn (): array => $this->builder->orderPlaced($event));
    }

    public function onOrderPaid(OrderPaid $event): void
    {
        $this->run(fn (): array => $this->builder->orderPaid($event));
    }

    public function onOrderStatusChanged(OrderStatusChanged $event): void
    {
        $this->run(fn (): array => $this->builder->orderStatusChanged($event));
    }

    public function onOrderCancelled(OrderCancelled $event): void
    {
        $this->run(fn (): array => $this->builder->orderCancelled($event));
    }

    public function onPaymentSucceeded(PaymentSucceeded $event): void
    {
        $this->run(fn (): array => $this->builder->paymentSucceeded($event));
    }

    public function onPaymentFailed(PaymentFailed $event): void
    {
        $this->run(fn (): array => $this->builder->paymentFailed($event));
    }

    public function onRefundCreated(RefundCreated $event): void
    {
        $this->run(fn (): array => $this->builder->refundRequired($event));
    }

    public function onDebtRepaymentRecorded(DebtRepaymentRecorded $event): void
    {
        $this->run(fn (): array => $this->builder->debtRepayment($event));
    }

    /**
     * @param  Closure(): list<NotificationMessage>  $build
     */
    private function run(Closure $build): void
    {
        try {
            foreach ($build() as $message) {
                $this->notifier->notify($message);
            }
        } catch (Throwable $e) {
            Log::error('notification.listener_failed', ['error' => $e->getMessage()]);
        }
    }
}
