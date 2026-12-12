<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Providers;

use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Inventory\Contracts\StockAdjustmentPort;
use App\Modules\Inventory\Contracts\StockAllocator;
use App\Modules\Inventory\Contracts\StockConversionPort;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Inventory\Services\GoodsReceiptService;
use App\Modules\Inventory\Services\InventoryQueryService;
use App\Modules\Inventory\Services\StockAdjustmentService;
use App\Modules\Inventory\Services\StockAllocationService;
use App\Modules\Inventory\Services\StockConversionService;
use App\Modules\Inventory\Services\WarehouseService;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Supplier\Contracts\PurchaseOrderPort;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\SequenceGenerator;
use App\Shared\Support\BusinessTime;
use Illuminate\Support\ServiceProvider;

final class InventoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(WarehouseService::class);
        $this->app->alias(WarehouseService::class, WarehouseDirectory::class);

        $this->app->singleton(InventoryQueryService::class, function ($app): InventoryQueryService {
            return new InventoryQueryService(
                warehouses: $app->make(WarehouseDirectory::class),
                time: $app->make(BusinessTime::class),
            );
        });
        $this->app->alias(InventoryQueryService::class, StockQuery::class);

        $this->app->singleton(GoodsReceiptService::class, function ($app): GoodsReceiptService {
            return new GoodsReceiptService(
                db: $app->make('db')->connection(),
                warehouses: $app->make(WarehouseDirectory::class),
                products: $app->make(ProductCatalog::class),
                purchaseOrders: $app->make(PurchaseOrderPort::class),
                sequences: $app->make(SequenceGenerator::class),
                audit: $app->make(AuditLogger::class),
                time: $app->make(BusinessTime::class),
            );
        });
        $this->app->alias(GoodsReceiptService::class, GoodsReceiptPort::class);

        $this->app->singleton(StockAllocationService::class, function ($app): StockAllocationService {
            return new StockAllocationService(
                db: $app->make('db')->connection(),
                warehouses: $app->make(WarehouseDirectory::class),
                time: $app->make(BusinessTime::class),
            );
        });
        $this->app->alias(StockAllocationService::class, StockAllocator::class);

        $this->app->singleton(StockAdjustmentService::class, function ($app): StockAdjustmentService {
            return new StockAdjustmentService(
                db: $app->make('db')->connection(),
                warehouses: $app->make(WarehouseDirectory::class),
                products: $app->make(ProductCatalog::class),
                sequences: $app->make(SequenceGenerator::class),
                audit: $app->make(AuditLogger::class),
                time: $app->make(BusinessTime::class),
            );
        });
        $this->app->alias(StockAdjustmentService::class, StockAdjustmentPort::class);

        $this->app->singleton(StockConversionService::class, function ($app): StockConversionService {
            return new StockConversionService(
                db: $app->make('db')->connection(),
                warehouses: $app->make(WarehouseDirectory::class),
                sequences: $app->make(SequenceGenerator::class),
                audit: $app->make(AuditLogger::class),
                time: $app->make(BusinessTime::class),
            );
        });
        $this->app->alias(StockConversionService::class, StockConversionPort::class);
    }
}
