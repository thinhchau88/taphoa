<?php

declare(strict_types=1);

namespace App\Modules\Role\Contracts;

use App\Modules\Role\DTOs\PermissionData;
use App\Modules\Role\DTOs\RoleData;

interface RoleCatalog
{
    /**
     * @return list<RoleData>
     */
    public function allRoles(): array;

    /**
     * @return list<PermissionData>
     */
    public function allPermissions(): array;

    public function findRole(int $roleId): ?RoleData;

    /**
     * @return list<RoleData>
     */
    public function rolesForAdmin(int $adminId): array;

    /**
     * @param  list<int>  $roleIds
     */
    public function syncAdminRoles(int $adminId, array $roleIds, ?int $actorAdminId = null, ?string $actorName = null): void;

    /**
     * @param  list<int>  $permissionIds
     */
    public function createRole(string $code, string $name, ?string $description, array $permissionIds, ?int $actorAdminId = null, ?string $actorName = null): RoleData;

    /**
     * @param  list<int>  $permissionIds
     */
    public function updateRole(int $roleId, string $name, ?string $description, array $permissionIds, ?int $actorAdminId = null, ?string $actorName = null): RoleData;

    public function deleteRole(int $roleId, ?int $actorAdminId = null, ?string $actorName = null): void;
}
