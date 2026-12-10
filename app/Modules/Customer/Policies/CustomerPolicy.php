<?php

declare(strict_types=1);

namespace App\Modules\Customer\Policies;

use App\Modules\Customer\Models\Customer;
use App\Modules\Role\Contracts\PermissionChecker;
use App\Shared\Contracts\AuthorizableAdmin;

final class CustomerPolicy
{
    public function __construct(
        private readonly PermissionChecker $checker,
    ) {}

    public function viewAny(mixed $user): bool
    {
        return $user instanceof AuthorizableAdmin
            && $user->isActiveAdmin()
            && ($this->checker->adminHasPermission($user->adminId(), 'customer.view')
                || $this->checker->adminHasPermission($user->adminId(), 'customers.manage'));
    }

    public function view(mixed $user, Customer $customer): bool
    {
        if ($user instanceof AuthorizableAdmin && $user->isActiveAdmin()) {
            return $this->checker->adminHasPermission($user->adminId(), 'customer.view')
                || $this->checker->adminHasPermission($user->adminId(), 'customers.manage');
        }

        return $user instanceof Customer && $user->id === $customer->id;
    }

    public function changeGroup(mixed $user, Customer $customer): bool
    {
        if (! $user instanceof AuthorizableAdmin || ! $user->isActiveAdmin()) {
            return false;
        }

        if ($customer->is_walk_in) {
            return false;
        }

        return $this->checker->adminHasPermission($user->adminId(), 'customer.change_group')
            || $this->checker->adminHasPermission($user->adminId(), 'customers.manage');
    }

    public function updateStatus(mixed $user, Customer $customer): bool
    {
        if (! $user instanceof AuthorizableAdmin || ! $user->isActiveAdmin()) {
            return false;
        }

        if ($customer->is_walk_in) {
            return false;
        }

        return $this->checker->adminHasPermission($user->adminId(), 'customer.update')
            || $this->checker->adminHasPermission($user->adminId(), 'customers.manage');
    }
}
