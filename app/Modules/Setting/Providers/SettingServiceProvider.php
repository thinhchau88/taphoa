<?php

declare(strict_types=1);

namespace App\Modules\Setting\Providers;

use App\Modules\Setting\Contracts\SettingManager;
use App\Modules\Setting\Contracts\SettingReader;
use App\Modules\Setting\Services\DatabaseSettingReader;
use App\Modules\Setting\Services\SettingManagementService;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;
use Throwable;

final class SettingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: one instance per request/job, so its in-memory copy never goes stale in a worker.
        $this->app->scoped(SettingReader::class, DatabaseSettingReader::class);
        $this->app->bind(SettingManager::class, SettingManagementService::class);
    }

    public function boot(): void
    {
        // Both base layouts show the store profile (name, phone, address...).
        View::composer(
            ['components.layouts.storefront', 'components.layouts.admin'],
            function (ViewInstance $view): void {
                $view->with('store', $this->storeProfile());
            },
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function storeProfile(): array
    {
        try {
            $store = $this->app->make(SettingReader::class)->group('store');
        } catch (Throwable $e) {
            // The layouts are also used by error pages: never let a database
            // problem break the page that reports it.
            report($e);
            $store = [];
        }

        $store['name'] = $store['name'] ?? config('app.name');

        return $store;
    }
}
