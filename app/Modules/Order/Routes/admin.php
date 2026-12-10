<?php

declare(strict_types=1);

use App\Modules\Order\Http\Controllers\Admin\OrderController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'active.account'])->group(function (): void {
    Route::get('orders', [OrderController::class, 'index'])
        ->middleware('permission:order.view')
        ->name('orders.index');

    Route::get('orders/{orderId}', [OrderController::class, 'show'])
        ->middleware('permission:order.view')
        ->name('orders.show');

    Route::post('orders/{orderId}/transition', [OrderController::class, 'transition'])
        ->middleware('permission:orders.update')
        ->name('orders.transition');

    Route::post('orders/{orderId}/cancel', [OrderController::class, 'cancel'])
        ->middleware('permission:order.cancel')
        ->name('orders.cancel');
});
