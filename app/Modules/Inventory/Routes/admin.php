<?php

declare(strict_types=1);

use App\Modules\Inventory\Http\Controllers\Admin\GoodsReceiptController;
use App\Modules\Inventory\Http\Controllers\Admin\InventoryController;
use App\Modules\Inventory\Http\Controllers\Admin\StockAdjustmentController;
use App\Modules\Inventory\Http\Controllers\Admin\StockConversionController;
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

    Route::get('goods-receipts/{receiptId}', [GoodsReceiptController::class, 'show'])
        ->middleware('permission:inventory.view')
        ->name('goods-receipts.show');

    Route::post('goods-receipts/{receiptId}/images', [GoodsReceiptController::class, 'storeImages'])
        ->middleware('permission:inventory.receipt.create')
        ->name('goods-receipts.images.store');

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

    // Explicit stock unit conversions (split/merge & reversal — all guarded by inventory.convert)
    Route::get('stock-conversions', [StockConversionController::class, 'index'])
        ->middleware('permission:inventory.convert')
        ->name('stock-conversions.index');

    Route::get('stock-conversions/create', [StockConversionController::class, 'create'])
        ->middleware('permission:inventory.convert')
        ->name('stock-conversions.create');

    Route::get('stock-conversions/options', [StockConversionController::class, 'options'])
        ->middleware('permission:inventory.convert')
        ->name('stock-conversions.options');

    Route::post('stock-conversions', [StockConversionController::class, 'store'])
        ->middleware('permission:inventory.convert')
        ->name('stock-conversions.store');

    Route::get('stock-conversions/{conversionId}', [StockConversionController::class, 'show'])
        ->middleware('permission:inventory.convert')
        ->name('stock-conversions.show');

    Route::post('stock-conversions/{conversionId}/reverse', [StockConversionController::class, 'reverse'])
        ->middleware('permission:inventory.convert')
        ->name('stock-conversions.reverse');
});
