<?php

declare(strict_types=1);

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
});
