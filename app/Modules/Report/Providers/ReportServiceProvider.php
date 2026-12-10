<?php

declare(strict_types=1);

namespace App\Modules\Report\Providers;

use App\Modules\Report\Contracts\DashboardMetrics;
use App\Modules\Report\Services\DashboardService;
use Illuminate\Support\ServiceProvider;

final class ReportServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DashboardService::class);
        $this->app->bind(DashboardMetrics::class, DashboardService::class);
    }
}
