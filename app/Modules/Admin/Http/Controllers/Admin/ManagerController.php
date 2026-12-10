<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Contracts\AdminDirectory;
use App\Modules\Admin\Contracts\AdminManager;
use App\Modules\Admin\Enums\AdminStatus;
use App\Modules\Admin\Http\Requests\StoreManagerRequest;
use App\Modules\Admin\Http\Requests\UpdateManagerRequest;
use App\Modules\Admin\Models\Admin;
use App\Modules\Role\Contracts\RoleCatalog;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class ManagerController extends Controller
{
    public function __construct(
        private readonly AdminManager $manager,
        private readonly AdminDirectory $directory,
        private readonly RoleCatalog $roles,
    ) {}

    public function index(): View
    {
        return view('admin.admins.index', [
            'admins' => $this->manager->listAll(),
        ]);
    }

    public function create(): View
    {
        return view('admin.admins.form', [
            'target' => null,
            'roles' => $this->roles->allRoles(),
        ]);
    }

    public function store(StoreManagerRequest $request): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validated();

        $avatarPath = $request->hasFile('avatar')
            ? $request->file('avatar')->store('avatars/admins', 'public') ?: null
            : null;

        /** @var list<int> $roleIds */
        $roleIds = array_map('intval', $data['roles'] ?? []);

        $this->manager->createManager(
            name: (string) $data['name'],
            email: (string) $data['email'],
            phone: isset($data['phone']) ? (string) $data['phone'] : null,
            password: (string) $data['password'],
            roleIds: $roleIds,
            avatarPath: $avatarPath,
            actorAdminId: $actor->adminId(),
            actorName: $actor->adminName(),
        );

        return redirect()->route('admin.admins.index')->with('success', 'Đã tạo tài khoản nhân viên.');
    }

    public function edit(int $adminId): View
    {
        $target = $this->directory->find($adminId);
        abort_if($target === null, 404);

        return view('admin.admins.form', [
            'target' => $target,
            'roles' => $this->roles->allRoles(),
        ]);
    }

    public function update(UpdateManagerRequest $request, int $adminId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $targetModel = Admin::query()->findOrFail($adminId);
        Gate::forUser($actor)->authorize('update', $targetModel);

        $data = $request->validated();
        $avatarPath = $request->hasFile('avatar')
            ? $request->file('avatar')->store('avatars/admins', 'public') ?: null
            : null;

        /** @var list<int> $roleIds */
        $roleIds = array_map('intval', $data['roles'] ?? []);

        $this->manager->updateManager(
            adminId: $adminId,
            name: (string) $data['name'],
            email: (string) $data['email'],
            phone: isset($data['phone']) ? (string) $data['phone'] : null,
            password: isset($data['password']) && $data['password'] !== '' ? (string) $data['password'] : null,
            roleIds: $roleIds,
            avatarPath: $avatarPath,
            actorAdminId: $actor->adminId(),
            actorName: $actor->adminName(),
        );

        return redirect()->route('admin.admins.index')->with('success', 'Đã cập nhật tài khoản nhân viên.');
    }

    public function toggleStatus(Request $request, int $adminId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $targetModel = Admin::query()->findOrFail($adminId);
        Gate::forUser($actor)->authorize('toggleStatus', $targetModel);

        $newStatus = $targetModel->status === AdminStatus::ACTIVE
            ? AdminStatus::DISABLED
            : AdminStatus::ACTIVE;

        $this->manager->setStatus(
            adminId: $adminId,
            status: $newStatus,
            actorAdminId: $actor->adminId(),
            actorName: $actor->adminName(),
        );

        return redirect()->route('admin.admins.index')->with('success', 'Đã cập nhật trạng thái tài khoản.');
    }
}
