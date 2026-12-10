<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Contracts\AdminDirectory;
use App\Modules\Admin\Contracts\AdminManager;
use App\Modules\Admin\DTOs\AdminData;
use App\Modules\Admin\Enums\AdminStatus;
use App\Modules\Admin\Events\AdminCreated;
use App\Modules\Admin\Events\AdminStatusChanged;
use App\Modules\Admin\Models\Admin;
use App\Modules\Role\Contracts\RoleCatalog;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Event;

final class AdminManagementService implements AdminDirectory, AdminManager
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly RoleCatalog $roles,
        private readonly AuditLogger $audit,
        private readonly BusinessTime $time,
    ) {}

    public function find(int $adminId): ?AdminData
    {
        $admin = Admin::query()->find($adminId);

        return $admin ? $this->toAdminData($admin) : null;
    }

    public function findByIdentifier(string $identifier): ?AdminData
    {
        $trimmed = trim($identifier);
        if ($trimmed === '') {
            return null;
        }

        $admin = Admin::query()
            ->where(function ($query) use ($trimmed): void {
                $query->where('email', $trimmed)->orWhere('phone', $trimmed);
            })
            ->first();

        return $admin ? $this->toAdminData($admin) : null;
    }

    public function recordLogin(int $adminId, ?string $ipAddress): void
    {
        Admin::query()
            ->where('id', $adminId)
            ->update([
                'last_login_at' => $this->time->now(),
                'last_login_ip' => $ipAddress,
            ]);
    }

    /**
     * @return list<AdminData>
     */
    public function listAll(): array
    {
        return Admin::query()
            ->orderByDesc('is_super_admin')
            ->orderBy('name')
            ->get()
            ->map(fn (Admin $admin): AdminData => $this->toAdminData($admin))
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $roleIds
     */
    public function createManager(
        string $name,
        string $email,
        ?string $phone,
        string $password,
        array $roleIds,
        ?string $avatarPath = null,
        ?int $actorAdminId = null,
        ?string $actorName = null,
    ): AdminData {
        $normalizedEmail = mb_strtolower(trim($email));
        $normalizedPhone = $phone !== null && trim($phone) !== '' ? trim($phone) : null;

        $admin = $this->db->transaction(function () use (
            $name,
            $normalizedEmail,
            $normalizedPhone,
            $password,
            $roleIds,
            $avatarPath,
            $actorAdminId,
            $actorName,
        ): Admin {
            if (Admin::withTrashed()->where('email', $normalizedEmail)->exists()) {
                throw new BusinessException('Email nhân viên đã tồn tại trong hệ thống.', 'admin.duplicate_email');
            }

            if ($normalizedPhone !== null && Admin::withTrashed()->where('phone', $normalizedPhone)->exists()) {
                throw new BusinessException('Số điện thoại nhân viên đã tồn tại trong hệ thống.', 'admin.duplicate_phone');
            }

            $admin = Admin::query()->create([
                'name' => trim($name),
                'email' => $normalizedEmail,
                'phone' => $normalizedPhone,
                'password' => $password,
                'avatar_path' => $avatarPath,
                'is_super_admin' => false,
                'status' => AdminStatus::ACTIVE,
            ]);

            $this->roles->syncAdminRoles($admin->id, $roleIds, $actorAdminId, $actorName);

            $this->audit->record(
                module: 'Admin',
                action: 'admin.created',
                auditableType: 'ADMIN',
                auditableId: $admin->id,
                new: [
                    'name' => $admin->name,
                    'email' => $admin->email,
                    'phone' => $admin->phone,
                    'status' => $admin->status->value,
                    'role_ids' => $roleIds,
                ],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $admin;
        });

        Event::dispatch(new AdminCreated($admin->id, $admin->email));

        return $this->toAdminData($admin);
    }

    /**
     * @param  list<int>  $roleIds
     */
    public function updateManager(
        int $adminId,
        string $name,
        string $email,
        ?string $phone,
        ?string $password,
        array $roleIds,
        ?string $avatarPath = null,
        ?int $actorAdminId = null,
        ?string $actorName = null,
    ): AdminData {
        $normalizedEmail = mb_strtolower(trim($email));
        $normalizedPhone = $phone !== null && trim($phone) !== '' ? trim($phone) : null;

        $admin = $this->db->transaction(function () use (
            $adminId,
            $name,
            $normalizedEmail,
            $normalizedPhone,
            $password,
            $roleIds,
            $avatarPath,
            $actorAdminId,
            $actorName,
        ): Admin {
            $admin = Admin::query()->lockForUpdate()->findOrFail($adminId);

            if (Admin::withTrashed()->where('email', $normalizedEmail)->where('id', '!=', $admin->id)->exists()) {
                throw new BusinessException('Email nhân viên đã được sử dụng.', 'admin.duplicate_email');
            }

            if ($normalizedPhone !== null && Admin::withTrashed()->where('phone', $normalizedPhone)->where('id', '!=', $admin->id)->exists()) {
                throw new BusinessException('Số điện thoại nhân viên đã được sử dụng.', 'admin.duplicate_phone');
            }

            $old = [
                'name' => $admin->name,
                'email' => $admin->email,
                'phone' => $admin->phone,
            ];

            $admin->name = trim($name);
            $admin->email = $normalizedEmail;
            $admin->phone = $normalizedPhone;

            if ($avatarPath !== null) {
                $admin->avatar_path = $avatarPath;
            }

            if ($password !== null && $password !== '') {
                $admin->password = $password;
                $admin->password_changed_at = $this->time->now();
            }

            $admin->save();

            // Super admin roles cannot be stripped by manager editing.
            if (! $admin->is_super_admin) {
                $this->roles->syncAdminRoles($admin->id, $roleIds, $actorAdminId, $actorName);
            }

            $this->audit->record(
                module: 'Admin',
                action: 'admin.updated',
                auditableType: 'ADMIN',
                auditableId: $admin->id,
                old: $old,
                new: [
                    'name' => $admin->name,
                    'email' => $admin->email,
                    'phone' => $admin->phone,
                ],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $admin;
        });

        return $this->toAdminData($admin);
    }

    public function setStatus(
        int $adminId,
        AdminStatus $status,
        ?int $actorAdminId = null,
        ?string $actorName = null,
    ): AdminData {
        $admin = $this->db->transaction(function () use ($adminId, $status, $actorAdminId, $actorName): Admin {
            $admin = Admin::query()->lockForUpdate()->findOrFail($adminId);

            if ($admin->is_super_admin && $status !== AdminStatus::ACTIVE) {
                throw new BusinessException('Không thể khóa tài khoản Super Admin.', 'admin.super_admin_protected');
            }

            if ($actorAdminId !== null && $actorAdminId === $admin->id && $status !== AdminStatus::ACTIVE) {
                throw new BusinessException('Không thể tự khóa tài khoản đang đăng nhập.', 'admin.self_disable_forbidden');
            }

            $oldStatus = $admin->status->value;
            $admin->status = $status;
            $admin->save();

            $this->audit->record(
                module: 'Admin',
                action: 'admin.status_changed',
                auditableType: 'ADMIN',
                auditableId: $admin->id,
                old: ['status' => $oldStatus],
                new: ['status' => $status->value],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $admin;
        });

        Event::dispatch(new AdminStatusChanged($admin->id, $status));

        return $this->toAdminData($admin);
    }

    public function updateOwnProfile(
        int $adminId,
        string $name,
        string $email,
        ?string $phone,
        ?string $avatarPath = null,
    ): AdminData {
        $normalizedEmail = mb_strtolower(trim($email));
        $normalizedPhone = $phone !== null && trim($phone) !== '' ? trim($phone) : null;

        $admin = $this->db->transaction(function () use ($adminId, $name, $normalizedEmail, $normalizedPhone, $avatarPath): Admin {
            $admin = Admin::query()->lockForUpdate()->findOrFail($adminId);

            if (Admin::withTrashed()->where('email', $normalizedEmail)->where('id', '!=', $admin->id)->exists()) {
                throw new BusinessException('Email đã được sử dụng bởi tài khoản khác.', 'admin.duplicate_email');
            }

            if ($normalizedPhone !== null && Admin::withTrashed()->where('phone', $normalizedPhone)->where('id', '!=', $admin->id)->exists()) {
                throw new BusinessException('Số điện thoại đã được sử dụng bởi tài khoản khác.', 'admin.duplicate_phone');
            }

            $admin->name = trim($name);
            $admin->email = $normalizedEmail;
            $admin->phone = $normalizedPhone;

            if ($avatarPath !== null) {
                $admin->avatar_path = $avatarPath;
            }

            $admin->save();

            return $admin;
        });

        return $this->toAdminData($admin);
    }

    public function changePassword(int $adminId, string $newPassword): void
    {
        $this->db->transaction(function () use ($adminId, $newPassword): void {
            $admin = Admin::query()->lockForUpdate()->findOrFail($adminId);
            $admin->password = $newPassword;
            $admin->password_changed_at = $this->time->now();
            $admin->save();
        });
    }

    private function toAdminData(Admin $admin): AdminData
    {
        return new AdminData(
            id: $admin->id,
            name: $admin->name,
            email: $admin->email,
            phone: $admin->phone,
            avatarPath: $admin->avatar_path,
            isSuperAdmin: $admin->is_super_admin,
            status: $admin->status,
            lastLoginAt: $admin->last_login_at,
            lastLoginIp: $admin->last_login_ip,
            roles: $this->roles->rolesForAdmin($admin->id),
        );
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
