<?php

declare(strict_types=1);

namespace App\Modules\Notification\Providers;

use App\Modules\Credit\Events\DebtRepaymentRecorded;
use App\Modules\Notification\Channels\EmailChannel;
use App\Modules\Notification\Channels\ZaloZnsChannel;
use App\Modules\Notification\Console\RetryFailedNotificationsCommand;
use App\Modules\Notification\Console\SendStockAlertsCommand;
use App\Modules\Notification\Contracts\Notifier;
use App\Modules\Notification\Listeners\DispatchBusinessNotifications;
use App\Modules\Notification\Services\NotificationService;
use App\Modules\Notification\Services\ZaloTokenManager;
use App\Modules\Order\Events\OrderCancelled;
use App\Modules\Order\Events\OrderPaid;
use App\Modules\Order\Events\OrderPlaced;
use App\Modules\Order\Events\OrderStatusChanged;
use App\Modules\Payment\Events\PaymentFailed;
use App\Modules\Payment\Events\PaymentSucceeded;
use App\Modules\Payment\Events\RefundCreated;
use App\Modules\Setting\Contracts\SettingReader;
use App\Shared\Support\BusinessTime;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class NotificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ZaloTokenManager::class);
        $this->app->singleton(EmailChannel::class);
        $this->app->singleton(ZaloZnsChannel::class, fn ($app): ZaloZnsChannel => new ZaloZnsChannel(
            $app->make(ZaloTokenManager::class),
            $app->make(SettingReader::class),
        ));

        $this->app->singleton(NotificationService::class, fn ($app): NotificationService => new NotificationService(
            [$app->make(EmailChannel::class), $app->make(ZaloZnsChannel::class)],
            $app->make(BusinessTime::class),
        ));
        $this->app->bind(Notifier::class, NotificationService::class);
    }

    public function boot(): void
    {
        $listener = DispatchBusinessNotifications::class;

        Event::listen(OrderPlaced::class, [$listener, 'onOrderPlaced']);
        Event::listen(OrderPaid::class, [$listener, 'onOrderPaid']);
        Event::listen(OrderStatusChanged::class, [$listener, 'onOrderStatusChanged']);
        Event::listen(OrderCancelled::class, [$listener, 'onOrderCancelled']);
        Event::listen(PaymentSucceeded::class, [$listener, 'onPaymentSucceeded']);
        Event::listen(PaymentFailed::class, [$listener, 'onPaymentFailed']);
        Event::listen(RefundCreated::class, [$listener, 'onRefundCreated']);
        Event::listen(DebtRepaymentRecorded::class, [$listener, 'onDebtRepaymentRecorded']);

        if ($this->app->runningInConsole()) {
            $this->commands([SendStockAlertsCommand::class, RetryFailedNotificationsCommand::class]);
        }
    }
}
