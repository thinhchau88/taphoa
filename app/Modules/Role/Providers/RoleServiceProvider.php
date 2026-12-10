<?php

declare(strict_types=1);

namespace App\Modules\Role\Providers;

use App\Modules\Role\Contracts\PermissionChecker;
use App\Modules\Role\Contracts\RoleCatalog;
use App\Modules\Role\Models\Role;
use App\Modules\Role\Policies\RolePolicy;
use App\Modules\Role\Services\RolePermissionService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Contracts\AuthorizableAdmin;
use App\Shared\Support\BusinessTime;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class RoleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RolePermissionService::class, function ($app): RolePermissionService {
            return new RolePermissionService(
                db: $app->make('db')->connection(),
                cache: $app->make(CacheRepository::class),
                audit: $app->make(AuditLogger::class),
                time: $app->make(BusinessTime::class),
            );
        });

        $this->app->alias(RolePermissionService::class, PermissionChecker::class);
        $this->app->alias(RolePermissionService::class, RoleCatalog::class);
    }

    public function boot(): void
    {
        Gate::policy(Role::class, RolePolicy::class);

        Gate::before(function (mixed $user, string $ability, array $arguments = []): ?bool {
            if (! $user instanceof AuthorizableAdmin) {
                return null;
            }

            // Disabled admins are denied every ability immediately.
            if (! $user->isActiveAdmin()) {
                return false;
            }

            // Super admin holds the highest authority across the system.
            if ($user->isSuperAdmin()) {
                return true;
            }

            // Direct permission code checks (e.g. Gate::allows('products.view') or @can('admin.view')).
            if ($arguments === [] && str_contains($ability, '.')) {
                return $this->app->make(PermissionChecker::class)
                    ->adminHasPermission($user->adminId(), $ability);
            }

            return null;
        });
    }
}
