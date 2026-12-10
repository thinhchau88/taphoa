<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Providers;

use App\Modules\Promotion\Contracts\PromotionDirectory;
use App\Modules\Promotion\Services\PromotionService;
use Illuminate\Support\ServiceProvider;

final class PromotionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PromotionService::class);
        $this->app->bind(PromotionDirectory::class, PromotionService::class);
    }
}
