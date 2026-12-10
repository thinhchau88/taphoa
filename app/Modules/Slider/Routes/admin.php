<?php

declare(strict_types=1);

use App\Modules\Slider\Http\Controllers\Admin\ContentController;
use App\Modules\Slider\Http\Controllers\Admin\FeaturedContentController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'active.account'])->group(function (): void {
    foreach (['sliders' => ['slider', 'sliderId'], 'banners' => ['banner', 'bannerId']] as $path => [$name, $param]) {
        Route::get($path, [ContentController::class, $name.'Index'])
            ->middleware('permission:slider.view')->name($path.'.index');
        Route::get($path.'/create', [ContentController::class, $name.'Create'])
            ->middleware('permission:slider.manage')->name($path.'.create');
        Route::post($path, [ContentController::class, $name.'Store'])
            ->middleware('permission:slider.manage')->name($path.'.store');
        Route::get($path.'/{'.$param.'}/edit', [ContentController::class, $name.'Edit'])
            ->middleware('permission:slider.manage')->name($path.'.edit');
        Route::put($path.'/{'.$param.'}', [ContentController::class, $name.'Update'])
            ->middleware('permission:slider.manage')->name($path.'.update');
        Route::delete($path.'/{'.$param.'}', [ContentController::class, $name.'Destroy'])
            ->middleware('permission:slider.manage')->name($path.'.destroy');
    }

    Route::get('featured', [FeaturedContentController::class, 'index'])
        ->middleware('permission:slider.view')->name('featured.index');
    Route::put('featured/categories', [FeaturedContentController::class, 'updateCategories'])
        ->middleware('permission:slider.manage')->name('featured.categories');
    Route::put('featured/products', [FeaturedContentController::class, 'updateProducts'])
        ->middleware('permission:slider.manage')->name('featured.products');
});
