<?php

declare(strict_types=1);

namespace App\Modules\POS\Providers;

use App\Modules\POS\Services\PosCartService;
use App\Modules\POS\Services\PosCatalogService;
use App\Modules\POS\Services\PosCheckoutService;
use App\Modules\POS\Services\PosCustomerService;
use App\Modules\POS\Services\PosOrderHistoryService;
use Illuminate\Support\ServiceProvider;

final class POSServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PosCatalogService::class);
        $this->app->singleton(PosCustomerService::class);
        $this->app->singleton(PosCartService::class);
        $this->app->singleton(PosCheckoutService::class);
        $this->app->singleton(PosOrderHistoryService::class);
    }
}
