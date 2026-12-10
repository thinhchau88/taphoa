<?php

declare(strict_types=1);

use App\Modules\Supplier\Http\Controllers\Admin\PurchaseOrderController;
use App\Modules\Supplier\Http\Controllers\Admin\SupplierController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'active.account'])->group(function (): void {
    Route::get('suppliers', [SupplierController::class, 'index'])
        ->middleware('permission:purchase.view')
        ->name('suppliers.index');

    Route::get('suppliers/create', [SupplierController::class, 'create'])
        ->middleware('permission:purchase.manage')
        ->name('suppliers.create');

    Route::post('suppliers', [SupplierController::class, 'store'])
        ->middleware('permission:purchase.manage')
        ->name('suppliers.store');

    Route::get('suppliers/{supplierId}/edit', [SupplierController::class, 'edit'])
        ->middleware('permission:purchase.manage')
        ->name('suppliers.edit');

    Route::put('suppliers/{supplierId}', [SupplierController::class, 'update'])
        ->middleware('permission:purchase.manage')
        ->name('suppliers.update');

    Route::delete('suppliers/{supplierId}', [SupplierController::class, 'destroy'])
        ->middleware('permission:purchase.manage')
        ->name('suppliers.destroy');

    Route::get('purchase-orders', [PurchaseOrderController::class, 'index'])
        ->middleware('permission:purchase.view')
        ->name('purchase-orders.index');

    Route::get('purchase-orders/create', [PurchaseOrderController::class, 'create'])
        ->middleware('permission:purchase.manage')
        ->name('purchase-orders.create');

    Route::post('purchase-orders', [PurchaseOrderController::class, 'store'])
        ->middleware('permission:purchase.manage')
        ->name('purchase-orders.store');

    Route::get('purchase-orders/{purchaseOrderId}', [PurchaseOrderController::class, 'show'])
        ->middleware('permission:purchase.view')
        ->name('purchase-orders.show');

    Route::post('purchase-orders/{purchaseOrderId}/cancel', [PurchaseOrderController::class, 'cancel'])
        ->middleware('permission:purchase.manage')
        ->name('purchase-orders.cancel');
});
