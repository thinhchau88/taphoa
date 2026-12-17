<?php

declare(strict_types=1);

use App\Modules\Product\Http\Controllers\Admin\AttributeController;
use App\Modules\Product\Http\Controllers\Admin\ProductController;
use App\Modules\Product\Http\Controllers\Admin\UnitController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'active.account'])->group(function (): void {
    Route::get('products', [ProductController::class, 'index'])
        ->middleware('permission:products.view')
        ->name('products.index');

    Route::get('products/create', [ProductController::class, 'create'])
        ->middleware('permission:products.create')
        ->name('products.create');

    Route::post('products', [ProductController::class, 'store'])
        ->middleware('permission:products.create')
        ->name('products.store');

    Route::get('products/{productId}/edit', [ProductController::class, 'edit'])
        ->middleware('permission:products.update')
        ->name('products.edit');

    Route::put('products/{productId}', [ProductController::class, 'update'])
        ->middleware('permission:products.update')
        ->name('products.update');

    Route::delete('products/{productId}', [ProductController::class, 'destroy'])
        ->middleware('permission:products.update')
        ->name('products.destroy');

    Route::post('products/{productId}/variants', [ProductController::class, 'storeVariant'])
        ->middleware('permission:products.update')
        ->name('products.variants.store');

    Route::post('products/{productId}/variants/generate', [ProductController::class, 'generateVariants'])
        ->middleware('permission:products.update')
        ->name('products.variants.generate');

    Route::delete('products/{productId}/variants/{variantId}', [ProductController::class, 'destroyVariant'])
        ->middleware('permission:products.update')
        ->name('products.variants.destroy');

    // Packaging / selling units per variant
    Route::post('products/{productId}/variants/{variantId}/units', [ProductController::class, 'storeVariantUnit'])
        ->middleware('permission:products.update')
        ->name('products.variants.units.store');

    Route::patch('products/{productId}/units/{variantUnitId}', [ProductController::class, 'updateVariantUnit'])
        ->middleware('permission:products.update')
        ->name('products.units.update');

    Route::post('products/{productId}/units/{variantUnitId}/barcodes', [ProductController::class, 'storeVariantUnitBarcode'])
        ->middleware('permission:products.update')
        ->name('products.units.barcodes.store');

    Route::post('products/{productId}/images', [ProductController::class, 'uploadImages'])
        ->middleware('permission:products.update')
        ->name('products.images.store');

    Route::patch('products/{productId}/images/{imageId}/primary', [ProductController::class, 'setPrimaryImage'])
        ->middleware('permission:products.update')
        ->name('products.images.primary');

    Route::patch('products/{productId}/images/reorder', [ProductController::class, 'reorderImages'])
        ->middleware('permission:products.update')
        ->name('products.images.reorder');

    Route::post('products/{productId}/images/{imageId}/replace', [ProductController::class, 'replaceImage'])
        ->middleware('permission:products.update')
        ->name('products.images.replace');

    Route::delete('products/{productId}/images/{imageId}', [ProductController::class, 'destroyImage'])
        ->middleware('permission:products.update')
        ->name('products.images.destroy');

    // Directional related products
    Route::post('products/{productId}/related', [ProductController::class, 'addRelatedProduct'])
        ->middleware('permission:products.update')
        ->name('products.related.store');

    Route::patch('products/{productId}/related/reorder', [ProductController::class, 'reorderRelatedProducts'])
        ->middleware('permission:products.update')
        ->name('products.related.reorder');

    Route::delete('products/{productId}/related/{relatedProductId}', [ProductController::class, 'removeRelatedProduct'])
        ->middleware('permission:products.update')
        ->name('products.related.destroy');

    // Quick price setup from product detail/edit
    Route::post('products/{productId}/quick-price', [ProductController::class, 'quickSetPrice'])
        ->middleware('permission:pricing.manage')
        ->name('products.quick-price');

    // Dynamic attributes
    Route::get('attributes', [AttributeController::class, 'index'])
        ->middleware('permission:products.view')
        ->name('attributes.index');

    Route::post('attributes', [AttributeController::class, 'store'])
        ->middleware('permission:products.create')
        ->name('attributes.store');

    // Units of measure (Cái, Lon, Lốc 6, Thùng 12, Thùng 24, ...)
    Route::get('units', [UnitController::class, 'index'])
        ->middleware('permission:products.view')
        ->name('units.index');

    Route::post('units', [UnitController::class, 'store'])
        ->middleware('permission:products.create')
        ->name('units.store');

    Route::put('units/{unitId}', [UnitController::class, 'update'])
        ->middleware('permission:products.update')
        ->name('units.update');

    Route::delete('units/{unitId}', [UnitController::class, 'destroy'])
        ->middleware('permission:products.update')
        ->name('units.destroy');

    Route::post('attributes/{attributeId}/values', [AttributeController::class, 'addValue'])
        ->middleware('permission:products.update')
        ->name('attributes.values.store');

    Route::delete('attributes/{attributeId}/values/{valueId}', [AttributeController::class, 'removeValue'])
        ->middleware('permission:products.update')
        ->name('attributes.values.destroy');

    Route::delete('attributes/{attributeId}', [AttributeController::class, 'destroy'])
        ->middleware('permission:products.update')
        ->name('attributes.destroy');
});
