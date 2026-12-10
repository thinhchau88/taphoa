<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Providers;

use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Contracts\PriceResolver;
use App\Modules\Pricing\Services\PricingService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Support\BusinessTime;
use Illuminate\Support\ServiceProvider;

final class PricingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PricingService::class, function ($app): PricingService {
            return new PricingService(
                db: $app->make('db')->connection(),
                customers: $app->make(CustomerDirectory::class),
                audit: $app->make(AuditLogger::class),
                time: $app->make(BusinessTime::class),
            );
        });

        $this->app->alias(PricingService::class, PriceResolver::class);
        $this->app->alias(PricingService::class, PriceListDirectory::class);
    }
}
