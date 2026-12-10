<?php

declare(strict_types=1);

namespace App\Modules\Admin\Policies;

use App\Modules\Admin\Models\Admin;
use App\Modules\Role\Contracts\PermissionChecker;
use App\Shared\Contracts\AuthorizableAdmin;

final class AdminPolicy
{
    public function __construct(
        private readonly PermissionChecker $checker,
    ) {}

    public function viewAny(mixed $user): bool
    {
        return $user instanceof AuthorizableAdmin
            && $user->isActiveAdmin()
            && $this->checker->adminHasPermission($user->adminId(), 'admin.view');
    }

    public function create(mixed $user): bool
    {
        return $user instanceof AuthorizableAdmin
            && $user->isActiveAdmin()
            && $this->checker->adminHasPermission($user->adminId(), 'admin.create');
    }

    public function update(mixed $user, Admin $target): bool
    {
        if (! $user instanceof AuthorizableAdmin || ! $user->isActiveAdmin()) {
            return false;
        }

        // Only a super admin may edit another super admin.
        if ($target->is_super_admin && ! $user->isSuperAdmin()) {
            return false;
        }

        return $this->checker->adminHasPermission($user->adminId(), 'admin.update');
    }

    public function toggleStatus(mixed $user, Admin $target): bool
    {
        if (! $user instanceof AuthorizableAdmin || ! $user->isActiveAdmin()) {
            return false;
        }

        if ($target->is_super_admin || $user->adminId() === $target->id) {
            return false;
        }

        return $this->checker->adminHasPermission($user->adminId(), 'admin.update');
    }
}
