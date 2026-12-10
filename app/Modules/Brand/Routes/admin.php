<?php

declare(strict_types=1);

use App\Modules\Brand\Http\Controllers\Admin\BrandController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'active.account'])->group(function (): void {
    Route::get('brands', [BrandController::class, 'index'])
        ->middleware('permission:brand.view')
        ->name('brands.index');

    Route::get('brands/create', [BrandController::class, 'create'])
        ->middleware('permission:brand.manage')
        ->name('brands.create');

    Route::post('brands', [BrandController::class, 'store'])
        ->middleware('permission:brand.manage')
        ->name('brands.store');

    Route::get('brands/{brandId}/edit', [BrandController::class, 'edit'])
        ->middleware('permission:brand.manage')
        ->name('brands.edit');

    Route::put('brands/{brandId}', [BrandController::class, 'update'])
        ->middleware('permission:brand.manage')
        ->name('brands.update');

    Route::delete('brands/{brandId}', [BrandController::class, 'destroy'])
        ->middleware('permission:brand.manage')
        ->name('brands.destroy');
});
