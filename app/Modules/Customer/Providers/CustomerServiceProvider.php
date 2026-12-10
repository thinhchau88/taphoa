<?php

declare(strict_types=1);

namespace App\Modules\Customer\Providers;

use App\Modules\Admin\Contracts\AdminDirectory;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Contracts\CustomerAddressBook;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Policies\CustomerPolicy;
use App\Modules\Customer\Services\CustomerAddressService;
use App\Modules\Customer\Services\CustomerService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\SequenceGenerator;
use App\Shared\Support\BusinessTime;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class CustomerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CustomerService::class, function ($app): CustomerService {
            return new CustomerService(
                db: $app->make('db')->connection(),
                sequences: $app->make(SequenceGenerator::class),
                audit: $app->make(AuditLogger::class),
                time: $app->make(BusinessTime::class),
                admins: $app->make(AdminDirectory::class),
            );
        });

        $this->app->alias(CustomerService::class, CustomerDirectory::class);
        $this->app->alias(CustomerService::class, CustomerAccountService::class);
        $this->app->singleton(CustomerAddressService::class);
        $this->app->bind(CustomerAddressBook::class, CustomerAddressService::class);
    }

    public function boot(): void
    {
        Gate::policy(Customer::class, CustomerPolicy::class);
    }
}
