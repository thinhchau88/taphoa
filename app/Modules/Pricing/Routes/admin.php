<?php

declare(strict_types=1);

use App\Modules\Pricing\Http\Controllers\Admin\PriceListController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'active.account'])->group(function (): void {
    Route::get('price-lists', [PriceListController::class, 'index'])
        ->middleware('permission:pricing.view')
        ->name('price-lists.index');

    Route::post('price-lists', [PriceListController::class, 'store'])
        ->middleware('permission:pricing.manage')
        ->name('price-lists.store');

    Route::get('price-lists/{priceListId}', [PriceListController::class, 'edit'])
        ->middleware('permission:pricing.view')
        ->name('price-lists.edit');

    Route::put('price-lists/{priceListId}', [PriceListController::class, 'update'])
        ->middleware('permission:pricing.manage')
        ->name('price-lists.update');

    Route::post('price-lists/{priceListId}/items', [PriceListController::class, 'storeItem'])
        ->middleware('permission:pricing.manage')
        ->name('price-lists.items.store');
});
