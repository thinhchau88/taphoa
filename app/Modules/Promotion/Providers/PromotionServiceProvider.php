<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Providers;

use App\Modules\Order\Events\OrderCancelled;
use App\Modules\Promotion\Contracts\PromotionAdmin;
use App\Modules\Promotion\Contracts\PromotionDirectory;
use App\Modules\Promotion\Listeners\RevertPromotionUsageOnCancel;
use App\Modules\Promotion\Services\PromotionAdminService;
use App\Modules\Promotion\Services\PromotionService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class PromotionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PromotionService::class);
        $this->app->bind(PromotionDirectory::class, PromotionService::class);
        $this->app->singleton(PromotionAdminService::class);
        $this->app->bind(PromotionAdmin::class, PromotionAdminService::class);
    }

    public function boot(): void
    {
        Event::listen(OrderCancelled::class, RevertPromotionUsageOnCancel::class);
    }
}
