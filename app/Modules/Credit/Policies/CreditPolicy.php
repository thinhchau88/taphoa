<?php

declare(strict_types=1);

namespace App\Modules\Credit\Policies;

use App\Modules\Credit\Models\CustomerCreditAccount;
use App\Modules\Role\Contracts\PermissionChecker;
use App\Shared\Contracts\AuthorizableAdmin;

final class CreditPolicy
{
    public function __construct(
        private readonly PermissionChecker $checker,
    ) {}

    public function viewAny(mixed $user): bool
    {
        return $user instanceof AuthorizableAdmin
            && $user->isActiveAdmin()
            && $this->checker->adminHasPermission($user->adminId(), 'credit.view');
    }

    public function view(mixed $user, CustomerCreditAccount $account): bool
    {
        return $this->viewAny($user);
    }

    public function manage(mixed $user): bool
    {
        return $user instanceof AuthorizableAdmin
            && $user->isActiveAdmin()
            && $this->checker->adminHasPermission($user->adminId(), 'credit.manage');
    }

    public function recordPayment(mixed $user): bool
    {
        return $user instanceof AuthorizableAdmin
            && $user->isActiveAdmin()
            && ($this->checker->adminHasPermission($user->adminId(), 'credit.record_payment')
                || $this->checker->adminHasPermission($user->adminId(), 'credit.manage'));
    }

    public function adjust(mixed $user): bool
    {
        return $user instanceof AuthorizableAdmin
            && $user->isActiveAdmin()
            && ($this->checker->adminHasPermission($user->adminId(), 'credit.adjust')
                || $this->checker->adminHasPermission($user->adminId(), 'credit.manage'));
    }

    public function reverse(mixed $user): bool
    {
        return $user instanceof AuthorizableAdmin
            && $user->isActiveAdmin()
            && ($this->checker->adminHasPermission($user->adminId(), 'credit.reverse')
                || $this->checker->adminHasPermission($user->adminId(), 'credit.manage'));
    }
}
