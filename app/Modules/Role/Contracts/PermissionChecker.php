<?php

declare(strict_types=1);

namespace App\Modules\Role\Contracts;

interface PermissionChecker
{
    public function adminHasPermission(int $adminId, string $permissionCode): bool;

    /**
     * @return list<string>
     */
    public function permissionsForAdmin(int $adminId): array;

    public function forgetAdminPermissions(int $adminId): void;
}
