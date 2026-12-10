<?php

declare(strict_types=1);

namespace App\Modules\Slider\Providers;

use App\Modules\Slider\Contracts\SliderDirectory;
use App\Modules\Slider\Services\SliderService;
use Illuminate\Support\ServiceProvider;

final class SliderServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SliderService::class);
        $this->app->bind(SliderDirectory::class, SliderService::class);
    }
}
