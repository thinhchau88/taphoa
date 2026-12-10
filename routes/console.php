<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled work (docs/queue-and-scheduler.md)
|--------------------------------------------------------------------------
| Requires one cron entry running `php artisan schedule:run` every minute.
| Every task uses withoutOverlapping so a slow provider can never stack runs.
| Times are in the shop time zone (config shop.display_timezone).
*/
$zone = (string) config('shop.display_timezone', 'Asia/Ho_Chi_Minh');

// Payments: last provider query, then expire overdue gateway payments and release their stock.
Schedule::command('payments:expire-pending')->everyMinute()->withoutOverlapping(10)->name('payments-expire-pending');
// Payments: recover callbacks that never arrived by asking the provider about open transactions.
Schedule::command('payments:query-pending')->everyFiveMinutes()->withoutOverlapping(10)->name('payments-query-pending');

// Notifications: re-queue failed deliveries that are still retryable.
Schedule::command('notifications:retry-failed')->everyFifteenMinutes()->withoutOverlapping(10)->name('notifications-retry-failed');
// Notifications: daily stock, near-expiry and expired digest.
Schedule::command('notifications:stock-alerts')->dailyAt('06:00')->timezone($zone)->withoutOverlapping(30)->name('notifications-stock-alerts');

// Queue hygiene: keep failed jobs for 30 days, then prune.
Schedule::command('queue:prune-failed --hours=720')->dailyAt('03:30')->timezone($zone)->name('queue-prune-failed');
// Restart workers daily so they pick up deployed code and release memory.
Schedule::command('queue:restart')->dailyAt('04:00')->timezone($zone)->name('queue-restart');
