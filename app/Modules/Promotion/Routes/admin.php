<?php

declare(strict_types=1);

use App\Modules\Promotion\Http\Controllers\Admin\ProductDiscountController;
use App\Modules\Promotion\Http\Controllers\Admin\PromotionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'active.account'])->group(function (): void {
    Route::get('promotions', [PromotionController::class, 'index'])
        ->middleware('permission:promotion.view')
        ->name('promotions.index');

    Route::get('promotions/create', [PromotionController::class, 'create'])
        ->middleware('permission:promotion.manage')
        ->name('promotions.create');

    Route::post('promotions', [PromotionController::class, 'store'])
        ->middleware('permission:promotion.manage')
        ->name('promotions.store');

    Route::get('promotions/{promotionId}/edit', [PromotionController::class, 'edit'])
        ->middleware('permission:promotion.manage')
        ->name('promotions.edit');

    Route::put('promotions/{promotionId}', [PromotionController::class, 'update'])
        ->middleware('permission:promotion.manage')
        ->name('promotions.update');

    Route::post('promotions/{promotionId}/toggle', [PromotionController::class, 'toggle'])
        ->middleware('permission:promotion.manage')
        ->name('promotions.toggle');

    // Product-level & selling-unit discounts
    Route::get('product-discounts', [ProductDiscountController::class, 'index'])
        ->middleware('permission:promotion.manage')
        ->name('product-discounts.index');

    Route::get('product-discounts/create', [ProductDiscountController::class, 'create'])
        ->middleware('permission:promotion.manage')
        ->name('product-discounts.create');

    Route::post('product-discounts', [ProductDiscountController::class, 'store'])
        ->middleware('permission:promotion.manage')
        ->name('product-discounts.store');

    Route::get('product-discounts/{discountId}/edit', [ProductDiscountController::class, 'edit'])
        ->middleware('permission:promotion.manage')
        ->name('product-discounts.edit');

    Route::put('product-discounts/{discountId}', [ProductDiscountController::class, 'update'])
        ->middleware('permission:promotion.manage')
        ->name('product-discounts.update');

    Route::post('product-discounts/{discountId}/toggle', [ProductDiscountController::class, 'toggle'])
        ->middleware('permission:promotion.manage')
        ->name('product-discounts.toggle');

    Route::delete('product-discounts/{discountId}', [ProductDiscountController::class, 'destroy'])
        ->middleware('permission:promotion.manage')
        ->name('product-discounts.destroy');
});
