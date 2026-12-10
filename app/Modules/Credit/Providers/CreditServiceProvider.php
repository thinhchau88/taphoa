<?php

declare(strict_types=1);

namespace App\Modules\Credit\Providers;

use App\Modules\Credit\Contracts\CreditLedger;
use App\Modules\Credit\Models\CustomerCreditAccount;
use App\Modules\Credit\Policies\CreditPolicy;
use App\Modules\Credit\Services\CreditService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class CreditServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CreditService::class);
        $this->app->bind(CreditLedger::class, CreditService::class);
    }

    public function boot(): void
    {
        Gate::policy(CustomerCreditAccount::class, CreditPolicy::class);
    }
}
