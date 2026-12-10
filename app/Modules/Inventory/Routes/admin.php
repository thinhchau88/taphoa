<?php

declare(strict_types=1);

use App\Modules\Inventory\Http\Controllers\Admin\GoodsReceiptController;
use App\Modules\Inventory\Http\Controllers\Admin\InventoryController;
use App\Modules\Inventory\Http\Controllers\Admin\StockAdjustmentController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'active.account'])->group(function (): void {
    Route::get('inventory', [InventoryController::class, 'index'])
        ->middleware('permission:inventory.view')
        ->name('inventory.index');

    Route::get('inventory/batches', [InventoryController::class, 'batches'])
        ->middleware('permission:inventory.view')
        ->name('inventory.batches');

    Route::get('inventory/transactions', [InventoryController::class, 'transactions'])
        ->middleware('permission:inventory.view')
        ->name('inventory.transactions');

    Route::get('inventory/alerts', [InventoryController::class, 'alerts'])
        ->middleware('permission:inventory.view')
        ->name('inventory.alerts');

    Route::get('goods-receipts', [GoodsReceiptController::class, 'index'])
        ->middleware('permission:inventory.view')
        ->name('goods-receipts.index');

    Route::get('goods-receipts/create', [GoodsReceiptController::class, 'create'])
        ->middleware('permission:inventory.receipt.create')
        ->name('goods-receipts.create');

    Route::post('goods-receipts', [GoodsReceiptController::class, 'store'])
        ->middleware('permission:inventory.receipt.post')
        ->name('goods-receipts.store');

    Route::get('stock-adjustments', [StockAdjustmentController::class, 'index'])
        ->middleware('permission:inventory.view')
        ->name('stock-adjustments.index');

    Route::post('stock-adjustments', [StockAdjustmentController::class, 'store'])
        ->middleware('permission:inventory.adjust.create')
        ->name('stock-adjustments.store');

    Route::post('stock-adjustments/{adjustmentId}/post', [StockAdjustmentController::class, 'post'])
        ->middleware('permission:inventory.adjust.post')
        ->name('stock-adjustments.post');

    Route::post('stock-adjustments/{adjustmentId}/cancel', [StockAdjustmentController::class, 'cancel'])
        ->middleware('permission:inventory.adjust.create')
        ->name('stock-adjustments.cancel');
});
