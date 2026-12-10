<?php

declare(strict_types=1);

namespace App\Shared\Modules;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Boots the business modules listed in config/modules.php.
 *
 * For each module it registers the module's own service provider when one
 * exists and mounts whichever route files the module ships. Conventions:
 *
 *   app/Modules/<Name>/Providers/<Name>ServiceProvider.php   bindings, events, policies
 *   app/Modules/<Name>/Routes/storefront.php                 customer website   (web)
 *   app/Modules/<Name>/Routes/admin.php                      back office        (web, /admin, admin.*)
 *   app/Modules/<Name>/Routes/pos.php                        point of sale      (web, /pos, pos.*)
 *   app/Modules/<Name>/Routes/webhook.php                    gateway callbacks  (/webhooks, no session)
 */
final class ModulesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach ($this->modules() as $module) {
            $provider = "App\\Modules\\{$module}\\Providers\\{$module}ServiceProvider";

            if (class_exists($provider)) {
                $this->app->register($provider);
            }
        }
    }

    public function boot(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        /** @var array<string, array{middleware: list<string>, prefix: string, as: string}> $groups */
        $groups = config('modules.route_groups', []);

        foreach ($this->modules() as $module) {
            foreach ($groups as $file => $group) {
                $path = app_path("Modules/{$module}/Routes/{$file}.php");

                if (is_file($path)) {
                    Route::middleware($group['middleware'])
                        ->prefix($group['prefix'])
                        ->as($group['as'])
                        ->group($path);
                }
            }
        }
    }

    /**
     * @return list<string>
     */
    private function modules(): array
    {
        /** @var list<string> $modules */
        $modules = config('modules.enabled', []);

        return $modules;
    }
}
