<?php

declare(strict_types=1);

namespace App\Modules\Category\Providers;

use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Category\Services\CategoryService;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\ServiceProvider;

final class CategoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CategoryService::class, function ($app): CategoryService {
            return new CategoryService(
                db: $app->make('db')->connection(),
                audit: $app->make(AuditLogger::class),
            );
        });

        $this->app->alias(CategoryService::class, CategoryCatalog::class);
    }
}
