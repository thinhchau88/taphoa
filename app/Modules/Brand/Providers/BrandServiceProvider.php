<?php

declare(strict_types=1);

namespace App\Modules\Brand\Providers;

use App\Modules\Brand\Contracts\BrandCatalog;
use App\Modules\Brand\Services\BrandService;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\ServiceProvider;

final class BrandServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(BrandService::class, function ($app): BrandService {
            return new BrandService(
                db: $app->make('db')->connection(),
                audit: $app->make(AuditLogger::class),
            );
        });

        $this->app->alias(BrandService::class, BrandCatalog::class);
    }
}
