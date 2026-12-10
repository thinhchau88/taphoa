<?php

declare(strict_types=1);

use App\Modules\Customer\Http\Controllers\Storefront\AccountController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:customer', 'active.account'])->prefix('account')->as('account.')->group(function (): void {
    Route::get('/', [AccountController::class, 'index'])->name('index');
    Route::put('/', [AccountController::class, 'update'])->name('update');

    Route::post('addresses', [AccountController::class, 'storeAddress'])->name('addresses.store');
    Route::post('addresses/{addressId}/default', [AccountController::class, 'setDefaultAddress'])->name('addresses.default');
    Route::delete('addresses/{addressId}', [AccountController::class, 'destroyAddress'])->name('addresses.destroy');

    Route::get('orders', [AccountController::class, 'orders'])->name('orders.index');
    Route::get('orders/{orderId}', [AccountController::class, 'showOrder'])->name('orders.show');
    Route::post('orders/{orderId}/cancel', [AccountController::class, 'cancelOrder'])->name('orders.cancel');

    Route::get('password', [AccountController::class, 'showPasswordForm'])->name('password');
    Route::put('password', [AccountController::class, 'updatePassword'])->name('password.update');
});
