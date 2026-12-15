<?php

declare(strict_types=1);

namespace App\Modules\Product\Providers;

use App\Modules\Brand\Contracts\BrandCatalog;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Product\Contracts\AttributeCatalog;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\Contracts\UnitCatalog;
use App\Modules\Product\Services\AttributeService;
use App\Modules\Product\Services\ProductService;
use App\Modules\Product\Services\UnitService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Support\BusinessTime;
use Illuminate\Support\ServiceProvider;

final class ProductServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AttributeService::class, function ($app): AttributeService {
            return new AttributeService(
                db: $app->make('db')->connection(),
                audit: $app->make(AuditLogger::class),
            );
        });

        $this->app->singleton(ProductService::class, function ($app): ProductService {
            return new ProductService(
                db: $app->make('db')->connection(),
                categories: $app->make(CategoryCatalog::class),
                brands: $app->make(BrandCatalog::class),
                attributes: $app->make(AttributeCatalog::class),
                audit: $app->make(AuditLogger::class),
                time: $app->make(BusinessTime::class),
            );
        });

        $this->app->singleton(UnitService::class, function ($app): UnitService {
            return new UnitService(
                db: $app->make('db')->connection(),
                audit: $app->make(AuditLogger::class),
            );
        });

        $this->app->alias(AttributeService::class, AttributeCatalog::class);
        $this->app->alias(ProductService::class, ProductCatalog::class);
        $this->app->alias(UnitService::class, UnitCatalog::class);
    }
}
