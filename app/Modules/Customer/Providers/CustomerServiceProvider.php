<?php

declare(strict_types=1);

namespace App\Modules\Customer\Providers;

use App\Modules\Admin\Contracts\AdminDirectory;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Contracts\CustomerAddressBook;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Customer\Contracts\WishlistContract;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Policies\CustomerPolicy;
use App\Modules\Customer\Services\CustomerAddressService;
use App\Modules\Customer\Services\CustomerService;
use App\Modules\Customer\Services\WishlistService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\SequenceGenerator;
use App\Shared\Support\BusinessTime;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

final class CustomerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CustomerService::class, function ($app): CustomerService {
            return new CustomerService(
                db: $app->make('db')->connection(),
                sequences: $app->make(SequenceGenerator::class),
                audit: $app->make(AuditLogger::class),
                time: $app->make(BusinessTime::class),
                admins: $app->make(AdminDirectory::class),
            );
        });

        $this->app->alias(CustomerService::class, CustomerDirectory::class);
        $this->app->alias(CustomerService::class, CustomerAccountService::class);
        $this->app->singleton(CustomerAddressService::class);
        $this->app->bind(CustomerAddressBook::class, CustomerAddressService::class);
        $this->app->singleton(WishlistService::class);
        $this->app->bind(WishlistContract::class, WishlistService::class);
    }

    public function boot(): void
    {
        Gate::policy(Customer::class, CustomerPolicy::class);

        // Single O(1) query per request for authenticated customers (0 DB queries for guests),
        // cached on request attributes so layout + storefront views share one lookup.
        View::composer([
            'components.layouts.storefront',
            'storefront.home',
            'storefront.catalog.index',
            'storefront.catalog.show',
        ], function ($view): void {
            $request = request();
            $cached = $request->attributes->get('_wishlist_product_ids');
            if (is_array($cached)) {
                /** @var list<int> $ids */
                $ids = $cached;
            } else {
                $customerId = Auth::guard('customer')->id();
                $guestIds = $request->hasSession() ? (array) $request->session()->get('wishlist_product_ids', []) : [];
                $ids = [];
                try {
                    $ids = $this->app->make(WishlistContract::class)->productIds(
                        $customerId !== null ? (int) $customerId : null,
                        array_values(array_map('intval', $guestIds)),
                    );
                } catch (\Throwable) {
                    // Header must never break a page.
                }
                $request->attributes->set('_wishlist_product_ids', $ids);
            }
            $view->with('wishlistedProductIds', $ids);
            $view->with('headerWishlistCount', count($ids));
        });
    }
}
