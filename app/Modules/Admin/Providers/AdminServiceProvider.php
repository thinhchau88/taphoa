<?php

declare(strict_types=1);

namespace App\Modules\Admin\Providers;

use App\Modules\Admin\Contracts\AdminDirectory;
use App\Modules\Admin\Contracts\AdminManager;
use App\Modules\Admin\Models\Admin;
use App\Modules\Admin\Policies\AdminPolicy;
use App\Modules\Admin\Services\AdminManagementService;
use App\Modules\Role\Contracts\RoleCatalog;
use App\Shared\Audit\AuditLogger;
use App\Shared\Support\BusinessTime;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class AdminServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AdminManagementService::class, function ($app): AdminManagementService {
            return new AdminManagementService(
                db: $app->make('db')->connection(),
                roles: $app->make(RoleCatalog::class),
                audit: $app->make(AuditLogger::class),
                time: $app->make(BusinessTime::class),
            );
        });

        $this->app->alias(AdminManagementService::class, AdminDirectory::class);
        $this->app->alias(AdminManagementService::class, AdminManager::class);
    }

    public function boot(): void
    {
        Gate::policy(Admin::class, AdminPolicy::class);
    }
}
