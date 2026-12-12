<?php

declare(strict_types=1);

namespace App\Modules\Sales\Providers;

use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Pricing\Contracts\PriceResolver;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Promotion\Contracts\ProductDiscountResolver;
use App\Modules\Sales\Actions\PlaceOnlineOrderAction;
use App\Modules\Sales\Actions\PlacePosOrderAction;
use App\Modules\Sales\Contracts\SaleCheckout;
use App\Modules\Sales\Contracts\StorefrontCatalogQuery;
use App\Modules\Sales\Services\OrderWorkflowCoordinator;
use App\Modules\Sales\Services\SaleQuoteService;
use App\Modules\Sales\Services\SalesCoordinator;
use App\Modules\Sales\Services\StorefrontCatalogService;
use Illuminate\Support\ServiceProvider;

final class SalesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(StorefrontCatalogService::class, function ($app): StorefrontCatalogService {
            return new StorefrontCatalogService(
                products: $app->make(ProductCatalog::class),
                pricing: $app->make(PriceResolver::class),
                customers: $app->make(CustomerDirectory::class),
                stockQuery: $app->make(StockQuery::class),
                productDiscounts: $app->make(ProductDiscountResolver::class),
            );
        });

        $this->app->alias(StorefrontCatalogService::class, StorefrontCatalogQuery::class);

        $this->app->singleton(SaleQuoteService::class);
        $this->app->singleton(PlaceOnlineOrderAction::class);
        $this->app->singleton(PlacePosOrderAction::class);
        $this->app->singleton(OrderWorkflowCoordinator::class);
        $this->app->singleton(SalesCoordinator::class);
        $this->app->bind(SaleCheckout::class, SalesCoordinator::class);
    }
}
