<?php

declare(strict_types=1);

namespace App\Modules\Role\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Role\Contracts\RoleCatalog;
use App\Modules\Role\DTOs\PermissionData;
use App\Modules\Role\Http\Requests\StoreRoleRequest;
use App\Modules\Role\Http\Requests\UpdateRoleRequest;
use App\Modules\Role\Models\Role;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class RoleController extends Controller
{
    public function __construct(
        private readonly RoleCatalog $roles,
    ) {}

    public function index(): View
    {
        $roles = $this->roles->allRoles();
        $permissionsByModule = $this->groupPermissions();

        return view('admin.role.index', [
            'roles' => $roles,
            'permissionsByModule' => $permissionsByModule,
        ]);
    }

    public function create(): View
    {
        return view('admin.role.form', [
            'role' => null,
            'permissionsByModule' => $this->groupPermissions(),
        ]);
    }

    public function store(StoreRoleRequest $request): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validated();

        /** @var list<int> $permissionIds */
        $permissionIds = array_map('intval', $data['permissions'] ?? []);

        $this->roles->createRole(
            code: (string) $data['code'],
            name: (string) $data['name'],
            description: isset($data['description']) ? (string) $data['description'] : null,
            permissionIds: $permissionIds,
            actorAdminId: $actor->adminId(),
            actorName: $actor->adminName(),
        );

        return redirect()->route('admin.roles.index')->with('success', 'Đã tạo vai trò mới.');
    }

    public function edit(int $roleId): View
    {
        $role = $this->roles->findRole($roleId);
        abort_if($role === null, 404);

        return view('admin.role.form', [
            'role' => $role,
            'permissionsByModule' => $this->groupPermissions(),
        ]);
    }

    public function update(UpdateRoleRequest $request, int $roleId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $roleModel = Role::query()->findOrFail($roleId);
        Gate::forUser($actor)->authorize('update', $roleModel);

        $data = $request->validated();

        /** @var list<int> $permissionIds */
        $permissionIds = array_map('intval', $data['permissions'] ?? []);

        $this->roles->updateRole(
            roleId: $roleId,
            name: (string) $data['name'],
            description: isset($data['description']) ? (string) $data['description'] : null,
            permissionIds: $permissionIds,
            actorAdminId: $actor->adminId(),
            actorName: $actor->adminName(),
        );

        return redirect()->route('admin.roles.index')->with('success', 'Đã cập nhật vai trò và phân quyền.');
    }

    public function destroy(int $roleId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $roleModel = Role::query()->findOrFail($roleId);
        Gate::forUser($actor)->authorize('delete', $roleModel);

        $this->roles->deleteRole(
            roleId: $roleId,
            actorAdminId: $actor->adminId(),
            actorName: $actor->adminName(),
        );

        return redirect()->route('admin.roles.index')->with('success', 'Đã xóa vai trò.');
    }

    /**
     * @return array<string, list<PermissionData>>
     */
    private function groupPermissions(): array
    {
        $grouped = [];

        foreach ($this->roles->allPermissions() as $permission) {
            $grouped[$permission->module][] = $permission;
        }

        return $grouped;
    }
}
