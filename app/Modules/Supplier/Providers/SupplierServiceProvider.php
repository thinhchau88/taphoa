<?php

declare(strict_types=1);

namespace App\Modules\Supplier\Providers;

use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Supplier\Contracts\PurchaseOrderPort;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use App\Modules\Supplier\Services\PurchaseOrderService;
use App\Modules\Supplier\Services\SupplierService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\SequenceGenerator;
use App\Shared\Support\BusinessTime;
use Illuminate\Support\ServiceProvider;

final class SupplierServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SupplierService::class, function ($app): SupplierService {
            return new SupplierService(
                db: $app->make('db')->connection(),
                sequences: $app->make(SequenceGenerator::class),
                audit: $app->make(AuditLogger::class),
            );
        });

        $this->app->singleton(PurchaseOrderService::class, function ($app): PurchaseOrderService {
            return new PurchaseOrderService(
                db: $app->make('db')->connection(),
                products: $app->make(ProductCatalog::class),
                sequences: $app->make(SequenceGenerator::class),
                audit: $app->make(AuditLogger::class),
                time: $app->make(BusinessTime::class),
            );
        });

        $this->app->alias(SupplierService::class, SupplierDirectory::class);
        $this->app->alias(PurchaseOrderService::class, PurchaseOrderPort::class);
    }
}
