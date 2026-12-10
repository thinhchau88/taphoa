<?php

declare(strict_types=1);

use App\Modules\Notification\Http\Controllers\Admin\NotificationLogController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'active.account'])->group(function (): void {
    Route::get('notifications', [NotificationLogController::class, 'index'])
        ->middleware('permission:notification.view')
        ->name('notifications.index');

    Route::get('notifications/{logId}', [NotificationLogController::class, 'show'])
        ->whereNumber('logId')
        ->middleware('permission:notification.view')
        ->name('notifications.show');

    Route::post('notifications/{logId}/resend', [NotificationLogController::class, 'resend'])
        ->whereNumber('logId')
        ->middleware('permission:notification.manage')
        ->name('notifications.resend');
});
