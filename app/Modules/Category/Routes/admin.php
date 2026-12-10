<?php

declare(strict_types=1);

use App\Modules\Category\Http\Controllers\Admin\CategoryController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'active.account'])->group(function (): void {
    Route::get('categories', [CategoryController::class, 'index'])
        ->middleware('permission:category.view')
        ->name('categories.index');

    Route::get('categories/create', [CategoryController::class, 'create'])
        ->middleware('permission:category.manage')
        ->name('categories.create');

    Route::post('categories', [CategoryController::class, 'store'])
        ->middleware('permission:category.manage')
        ->name('categories.store');

    Route::get('categories/{categoryId}/edit', [CategoryController::class, 'edit'])
        ->middleware('permission:category.manage')
        ->name('categories.edit');

    Route::put('categories/{categoryId}', [CategoryController::class, 'update'])
        ->middleware('permission:category.manage')
        ->name('categories.update');

    Route::delete('categories/{categoryId}', [CategoryController::class, 'destroy'])
        ->middleware('permission:category.manage')
        ->name('categories.destroy');
});
