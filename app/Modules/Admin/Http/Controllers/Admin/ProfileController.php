<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Contracts\AdminDirectory;
use App\Modules\Admin\Contracts\AdminManager;
use App\Modules\Admin\Http\Requests\ChangeAdminPasswordRequest;
use App\Modules\Admin\Http\Requests\UpdateOwnProfileRequest;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class ProfileController extends Controller
{
    public function __construct(
        private readonly AdminDirectory $directory,
        private readonly AdminManager $manager,
    ) {}

    public function show(): View
    {
        /** @var AuthorizableAdmin $admin */
        $admin = Auth::guard('admin')->user();

        return view('admin.profile', [
            'admin' => $this->directory->find($admin->adminId()),
        ]);
    }

    public function update(UpdateOwnProfileRequest $request): RedirectResponse
    {
        /** @var AuthorizableAdmin $admin */
        $admin = Auth::guard('admin')->user();
        $data = $request->validated();

        $avatarPath = $request->hasFile('avatar')
            ? $request->file('avatar')->store('avatars/admins', 'public') ?: null
            : null;

        $this->manager->updateOwnProfile(
            adminId: $admin->adminId(),
            name: (string) $data['name'],
            email: (string) $data['email'],
            phone: isset($data['phone']) ? (string) $data['phone'] : null,
            avatarPath: $avatarPath,
        );

        return redirect()->route('admin.profile')->with('success', 'Đã cập nhật hồ sơ cá nhân.');
    }

    public function updatePassword(ChangeAdminPasswordRequest $request): RedirectResponse
    {
        /** @var AuthorizableAdmin $admin */
        $admin = Auth::guard('admin')->user();
        $data = $request->validated();

        $this->manager->changePassword($admin->adminId(), (string) $data['password']);
        $request->session()->regenerate();

        return redirect()->route('admin.profile')->with('success', 'Đã đổi mật khẩu.');
    }
}
