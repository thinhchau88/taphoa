<?php

declare(strict_types=1);

use App\Modules\POS\Http\Controllers\PosController;
use App\Modules\POS\Http\Controllers\PosOrderController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'active.account'])->group(function (): void {
    Route::get('/', [PosController::class, 'index'])
        ->middleware('permission:pos.sell')
        ->name('index');

    Route::get('/products', [PosController::class, 'products'])
        ->middleware(['permission:pos.sell', 'throttle:120,1'])
        ->name('products');

    Route::get('/customers', [PosController::class, 'customers'])
        ->middleware(['permission:pos.sell', 'throttle:60,1'])
        ->name('customers');

    Route::get('/cart', [PosController::class, 'showCart'])
        ->middleware('permission:pos.sell')
        ->name('cart.show');

    Route::post('/cart/customer', [PosController::class, 'selectCustomer'])
        ->middleware('permission:pos.sell')
        ->name('cart.customer');

    Route::post('/cart/items', [PosController::class, 'addItem'])
        ->middleware('permission:pos.sell')
        ->name('cart.items.add');

    Route::patch('/cart/items/{variantUnitId}', [PosController::class, 'updateItem'])
        ->middleware('permission:pos.sell')
        ->name('cart.items.update');

    Route::delete('/cart/items/{variantUnitId}', [PosController::class, 'removeItem'])
        ->middleware('permission:pos.sell')
        ->name('cart.items.remove');

    Route::post('/cart/discount', [PosController::class, 'applyDiscount'])
        ->middleware('permission:pos.discount')
        ->name('cart.discount');

    Route::post('/cart/clear', [PosController::class, 'clearCart'])
        ->middleware('permission:pos.sell')
        ->name('cart.clear');

    Route::post('/checkout', [PosController::class, 'checkout'])
        ->middleware('permission:pos.sell')
        ->name('checkout');

    Route::get('/stock-conversions/options', [PosController::class, 'conversionOptions'])
        ->middleware(['permission:inventory.convert', 'throttle:120,1'])
        ->name('stock-conversions.options');

    Route::post('/stock-conversions', [PosController::class, 'convertStock'])
        ->middleware('permission:inventory.convert')
        ->name('stock-conversions.store');

    Route::get('/orders', [PosOrderController::class, 'index'])
        ->middleware('permission:pos.sell')
        ->name('orders.index');

    Route::get('/orders/{orderId}', [PosOrderController::class, 'show'])
        ->middleware('permission:pos.sell')
        ->name('orders.show');

    Route::get('/orders/{orderId}/receipt', [PosOrderController::class, 'receipt'])
        ->middleware('permission:pos.sell')
        ->name('orders.receipt');

    Route::post('/orders/{orderId}/cancel', [PosOrderController::class, 'cancel'])
        ->middleware('permission:order.cancel')
        ->name('orders.cancel');
});
