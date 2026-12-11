<?php

declare(strict_types=1);

namespace App\Modules\Cart\Providers;

use App\Modules\Cart\Contracts\CartServiceContract;
use App\Modules\Cart\Services\CartService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

final class CartServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CartService::class);
        $this->app->bind(CartServiceContract::class, CartService::class);
    }

    public function boot(): void
    {
        // Header cart badge: cheap quantity count, never creates a cart or session token.
        View::composer('components.layouts.storefront', function ($view): void {
            $request = request();
            $customerId = Auth::guard('customer')->id();
            $token = $request->hasSession() ? $request->session()->get('cart_token') : null;
            $count = 0;
            try {
                $count = $this->app->make(CartServiceContract::class)->itemCount(
                    $customerId !== null ? (int) $customerId : null,
                    is_string($token) ? $token : null,
                );
            } catch (\Throwable) {
                // The header must never break a page.
            }
            $view->with('headerCartCount', $count);
        });
    }
}
