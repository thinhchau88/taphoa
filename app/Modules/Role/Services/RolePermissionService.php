<?php

declare(strict_types=1);

namespace App\Modules\Role\Services;

use App\Modules\Role\Contracts\PermissionChecker;
use App\Modules\Role\Contracts\RoleCatalog;
use App\Modules\Role\DTOs\PermissionData;
use App\Modules\Role\DTOs\RoleData;
use App\Modules\Role\Events\AdminRolesChanged;
use App\Modules\Role\Events\RolePermissionsChanged;
use App\Modules\Role\Models\Permission;
use App\Modules\Role\Models\Role;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Support\BusinessTime;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Event;

final class RolePermissionService implements PermissionChecker, RoleCatalog
{
    private const CACHE_TTL_SECONDS = 3600;

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly CacheRepository $cache,
        private readonly AuditLogger $audit,
        private readonly BusinessTime $time,
    ) {}

    public function adminHasPermission(int $adminId, string $permissionCode): bool
    {
        return in_array($permissionCode, $this->permissionsForAdmin($adminId), true);
    }

    /**
     * @return list<string>
     */
    public function permissionsForAdmin(int $adminId): array
    {
        /** @var list<string> $codes */
        $codes = $this->cache->remember(
            $this->cacheKey($adminId),
            self::CACHE_TTL_SECONDS,
            function () use ($adminId): array {
                /** @var list<string> $rows */
                $rows = $this->db->table('permissions')
                    ->join('role_permissions', 'permissions.id', '=', 'role_permissions.permission_id')
                    ->join('admin_roles', 'role_permissions.role_id', '=', 'admin_roles.role_id')
                    ->where('admin_roles.admin_id', $adminId)
                    ->distinct()
                    ->orderBy('permissions.code')
                    ->pluck('permissions.code')
                    ->all();

                return array_map('strval', $rows);
            },
        );

        return $codes;
    }

    public function forgetAdminPermissions(int $adminId): void
    {
        $this->cache->forget($this->cacheKey($adminId));
    }

    /**
     * @return list<RoleData>
     */
    public function allRoles(): array
    {
        return Role::query()
            ->with('permissions:id,code')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role): RoleData => $this->toRoleData($role))
            ->values()
            ->all();
    }

    /**
     * @return list<PermissionData>
     */
    public function allPermissions(): array
    {
        return Permission::query()
            ->orderBy('module')
            ->orderBy('code')
            ->get()
            ->map(fn (Permission $permission): PermissionData => new PermissionData(
                id: $permission->id,
                code: $permission->code,
                module: $permission->module,
                name: $permission->name,
                description: $permission->description,
            ))
            ->values()
            ->all();
    }

    public function findRole(int $roleId): ?RoleData
    {
        $role = Role::query()->with('permissions:id,code')->find($roleId);

        return $role ? $this->toRoleData($role) : null;
    }

    /**
     * @return list<RoleData>
     */
    public function rolesForAdmin(int $adminId): array
    {
        return Role::query()
            ->join('admin_roles', 'roles.id', '=', 'admin_roles.role_id')
            ->where('admin_roles.admin_id', $adminId)
            ->select('roles.*')
            ->with('permissions:id,code')
            ->orderBy('roles.name')
            ->get()
            ->map(fn (Role $role): RoleData => $this->toRoleData($role))
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $roleIds
     */
    public function syncAdminRoles(int $adminId, array $roleIds, ?int $actorAdminId = null, ?string $actorName = null): void
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $roleIds)));

        $this->db->transaction(function () use ($adminId, $uniqueIds, $actorAdminId, $actorName): void {
            /** @var list<int> $oldRoleIds */
            $oldRoleIds = $this->db->table('admin_roles')
                ->where('admin_id', $adminId)
                ->orderBy('role_id')
                ->pluck('role_id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $this->db->table('admin_roles')->where('admin_id', $adminId)->delete();

            $now = $this->time->now();
            $rows = array_map(fn (int $roleId): array => [
                'admin_id' => $adminId,
                'role_id' => $roleId,
                'created_at' => $now,
            ], $uniqueIds);

            if ($rows !== []) {
                $this->db->table('admin_roles')->insert($rows);
            }

            $this->audit->record(
                module: 'Role',
                action: 'admin.roles_synced',
                auditableType: 'ADMIN',
                auditableId: $adminId,
                old: ['role_ids' => $oldRoleIds],
                new: ['role_ids' => $uniqueIds],
                actor: $this->actor($actorAdminId, $actorName),
            );
        });

        $this->forgetAdminPermissions($adminId);
        Event::dispatch(new AdminRolesChanged($adminId));
    }

    /**
     * @param  list<int>  $permissionIds
     */
    public function createRole(string $code, string $name, ?string $description, array $permissionIds, ?int $actorAdminId = null, ?string $actorName = null): RoleData
    {
        $normalizedCode = strtoupper(trim($code));
        $uniquePermissionIds = array_values(array_unique(array_map('intval', $permissionIds)));

        $role = $this->db->transaction(function () use ($normalizedCode, $name, $description, $uniquePermissionIds, $actorAdminId, $actorName): Role {
            if (Role::query()->where('code', $normalizedCode)->exists()) {
                throw new BusinessException('Mã vai trò đã tồn tại.', 'role.duplicate_code');
            }

            $role = Role::query()->create([
                'code' => $normalizedCode,
                'name' => trim($name),
                'description' => $description !== null ? trim($description) : null,
                'is_system' => false,
            ]);

            $this->syncRolePermissionsPivot($role->id, $uniquePermissionIds);

            $this->audit->record(
                module: 'Role',
                action: 'role.created',
                auditableType: 'ROLE',
                auditableId: $role->id,
                new: [
                    'code' => $role->code,
                    'name' => $role->name,
                    'permission_ids' => $uniquePermissionIds,
                ],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $role;
        });

        $role->load('permissions:id,code');

        return $this->toRoleData($role);
    }

    /**
     * @param  list<int>  $permissionIds
     */
    public function updateRole(int $roleId, string $name, ?string $description, array $permissionIds, ?int $actorAdminId = null, ?string $actorName = null): RoleData
    {
        $uniquePermissionIds = array_values(array_unique(array_map('intval', $permissionIds)));

        $role = $this->db->transaction(function () use ($roleId, $name, $description, $uniquePermissionIds, $actorAdminId, $actorName): Role {
            $role = Role::query()->lockForUpdate()->findOrFail($roleId);

            if ($role->code === Role::CODE_SUPER_ADMIN) {
                throw new BusinessException('Không thể sửa quyền của vai trò Super Admin.', 'role.super_admin_protected');
            }

            /** @var list<int> $oldPermissionIds */
            $oldPermissionIds = $this->db->table('role_permissions')
                ->where('role_id', $role->id)
                ->orderBy('permission_id')
                ->pluck('permission_id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $old = ['name' => $role->name, 'description' => $role->description, 'permission_ids' => $oldPermissionIds];

            $role->name = trim($name);
            $role->description = $description !== null ? trim($description) : null;
            $role->save();

            $this->syncRolePermissionsPivot($role->id, $uniquePermissionIds);

            $this->audit->record(
                module: 'Role',
                action: 'role.updated',
                auditableType: 'ROLE',
                auditableId: $role->id,
                old: $old,
                new: ['name' => $role->name, 'description' => $role->description, 'permission_ids' => $uniquePermissionIds],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $role;
        });

        $this->forgetPermissionsForRole($role->id);
        Event::dispatch(new RolePermissionsChanged($role->id, $role->code));

        $role->load('permissions:id,code');

        return $this->toRoleData($role);
    }

    public function deleteRole(int $roleId, ?int $actorAdminId = null, ?string $actorName = null): void
    {
        $affectedAdminIds = [];

        $this->db->transaction(function () use ($roleId, $actorAdminId, $actorName, &$affectedAdminIds): void {
            $role = Role::query()->lockForUpdate()->findOrFail($roleId);

            if ($role->is_system) {
                throw new BusinessException('Không thể xóa vai trò mặc định của hệ thống.', 'role.system_protected');
            }

            /** @var list<int> $affectedAdminIds */
            $affectedAdminIds = $this->db->table('admin_roles')
                ->where('role_id', $role->id)
                ->pluck('admin_id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            if ($affectedAdminIds !== []) {
                throw new BusinessException('Vai trò đang được gán cho nhân viên, vui lòng gỡ trước khi xóa.', 'role.in_use');
            }

            $old = ['code' => $role->code, 'name' => $role->name];
            $role->delete();

            $this->audit->record(
                module: 'Role',
                action: 'role.deleted',
                auditableType: 'ROLE',
                auditableId: $roleId,
                old: $old,
                actor: $this->actor($actorAdminId, $actorName),
            );
        });

        foreach ($affectedAdminIds as $adminId) {
            $this->forgetAdminPermissions($adminId);
        }
    }

    /**
     * @param  list<int>  $permissionIds
     */
    private function syncRolePermissionsPivot(int $roleId, array $permissionIds): void
    {
        $this->db->table('role_permissions')->where('role_id', $roleId)->delete();

        $now = $this->time->now();
        $rows = array_map(fn (int $permissionId): array => [
            'role_id' => $roleId,
            'permission_id' => $permissionId,
            'created_at' => $now,
        ], $permissionIds);

        if ($rows !== []) {
            $this->db->table('role_permissions')->insert($rows);
        }
    }

    private function forgetPermissionsForRole(int $roleId): void
    {
        $adminIds = $this->db->table('admin_roles')
            ->where('role_id', $roleId)
            ->pluck('admin_id');

        foreach ($adminIds as $adminId) {
            $this->forgetAdminPermissions((int) $adminId);
        }
    }

    private function toRoleData(Role $role): RoleData
    {
        /** @var list<string> $codes */
        $codes = $role->permissions->pluck('code')->map(fn ($c): string => (string) $c)->values()->all();

        return new RoleData(
            id: $role->id,
            code: $role->code,
            name: $role->name,
            description: $role->description,
            isSystem: $role->is_system,
            permissionCodes: $codes,
        );
    }

    private function cacheKey(int $adminId): string
    {
        return "role.admin_permissions.{$adminId}";
    }

    /**
     * @return array{type?: string, id?: int|null, name?: string|null}
     */
    private function actor(?int $adminId, ?string $name): array
    {
        if ($adminId === null) {
            return ['type' => AuditLogger::ACTOR_SYSTEM];
        }

        return [
            'type' => AuditLogger::ACTOR_ADMIN,
            'id' => $adminId,
            'name' => $name,
        ];
    }
}
