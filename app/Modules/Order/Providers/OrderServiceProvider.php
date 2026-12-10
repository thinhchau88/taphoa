<?php

declare(strict_types=1);

namespace App\Modules\Order\Providers;

use App\Modules\Order\Contracts\OrderDirectory;
use App\Modules\Order\Contracts\OrderPort;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Policies\OrderPolicy;
use App\Modules\Order\Services\OrderService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class OrderServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(OrderService::class);
        $this->app->bind(OrderDirectory::class, OrderService::class);
        $this->app->bind(OrderPort::class, OrderService::class);
    }

    public function boot(): void
    {
        Gate::policy(Order::class, OrderPolicy::class);
    }
}
