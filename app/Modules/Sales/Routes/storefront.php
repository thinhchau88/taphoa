<?php

declare(strict_types=1);

use App\Modules\Sales\Http\Controllers\Storefront\CartController;
use App\Modules\Sales\Http\Controllers\Storefront\CatalogController;
use App\Modules\Sales\Http\Controllers\Storefront\CheckoutController;
use App\Modules\Sales\Http\Controllers\Storefront\HomeController;
use App\Modules\Sales\Http\Controllers\Storefront\OrderTrackingController;
use App\Modules\Sales\Http\Controllers\Storefront\PageController;
use App\Modules\Sales\Http\Controllers\Storefront\WishlistController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/san-pham', [CatalogController::class, 'index'])->name('products.index');
Route::get('/san-pham/{slug}', [CatalogController::class, 'show'])->name('products.show');
Route::get('/danh-muc/{slug}', [CatalogController::class, 'category'])->name('categories.show');
Route::get('/khuyen-mai', [CatalogController::class, 'promotions'])->name('promotions.index');

Route::get('/gio-hang', [CartController::class, 'index'])->name('cart.index');
Route::get('/gio-hang/mini', [CartController::class, 'mini'])->name('cart.mini');
Route::post('/gio-hang/them', [CartController::class, 'addItem'])->name('cart.items.add');
Route::patch('/gio-hang/cap-nhat/{variantUnitId}', [CartController::class, 'updateItem'])->name('cart.items.update');
Route::delete('/gio-hang/xoa/{variantUnitId}', [CartController::class, 'removeItem'])->name('cart.items.remove');
Route::post('/gio-hang/xoa-tat-ca', [CartController::class, 'clear'])->name('cart.clear');

Route::get('/yeu-thich', [WishlistController::class, 'index'])->name('wishlist.index');
Route::post('/yeu-thich/toggle/{productId}', [WishlistController::class, 'toggle'])->name('wishlist.toggle');
Route::delete('/yeu-thich/{productId}', [WishlistController::class, 'remove'])->name('wishlist.remove');

Route::middleware(['auth:customer', 'active.account'])->group(function (): void {
    Route::get('/thanh-toan', [CheckoutController::class, 'index'])->name('checkout.index');
    Route::post('/thanh-toan', [CheckoutController::class, 'place'])
        ->middleware('throttle:15,1')
        ->name('checkout.place');
});

Route::get('/tra-cuu-don-hang', [OrderTrackingController::class, 'track'])
    ->middleware('throttle:20,1')
    ->name('orders.track');

Route::get('/gioi-thieu', [PageController::class, 'show'])->defaults('slug', 'about')->name('pages.about');
Route::get('/lien-he', [PageController::class, 'show'])->defaults('slug', 'contact')->name('pages.contact');
Route::get('/cau-hoi-thuong-gap', [PageController::class, 'show'])->defaults('slug', 'faq')->name('pages.faq');
Route::get('/chinh-sach-giao-hang', [PageController::class, 'show'])->defaults('slug', 'shipping')->name('pages.shipping');
Route::get('/chinh-sach-doi-tra', [PageController::class, 'show'])->defaults('slug', 'returns')->name('pages.returns');
