<?php

declare(strict_types=1);

namespace App\Modules\Role\Policies;

use App\Modules\Role\Contracts\PermissionChecker;
use App\Modules\Role\Models\Role;
use App\Shared\Contracts\AuthorizableAdmin;

final class RolePolicy
{
    public function __construct(
        private readonly PermissionChecker $checker,
    ) {}

    public function viewAny(mixed $user): bool
    {
        return $user instanceof AuthorizableAdmin
            && $user->isActiveAdmin()
            && $this->checker->adminHasPermission($user->adminId(), 'role.view');
    }

    public function create(mixed $user): bool
    {
        return $user instanceof AuthorizableAdmin
            && $user->isActiveAdmin()
            && $this->checker->adminHasPermission($user->adminId(), 'role.manage');
    }

    public function update(mixed $user, Role $role): bool
    {
        if (! $user instanceof AuthorizableAdmin || ! $user->isActiveAdmin()) {
            return false;
        }

        if ($role->code === Role::CODE_SUPER_ADMIN) {
            return false;
        }

        return $this->checker->adminHasPermission($user->adminId(), 'role.manage');
    }

    public function delete(mixed $user, Role $role): bool
    {
        if (! $user instanceof AuthorizableAdmin || ! $user->isActiveAdmin()) {
            return false;
        }

        if ($role->is_system) {
            return false;
        }

        return $this->checker->adminHasPermission($user->adminId(), 'role.manage');
    }
}
