<?php

declare(strict_types=1);

namespace App\Modules\Admin\Contracts;

use App\Modules\Admin\DTOs\AdminData;
use App\Modules\Admin\Enums\AdminStatus;

interface AdminManager
{
    /**
     * @return list<AdminData>
     */
    public function listAll(): array;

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
    ): AdminData;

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
    ): AdminData;

    public function setStatus(
        int $adminId,
        AdminStatus $status,
        ?int $actorAdminId = null,
        ?string $actorName = null,
    ): AdminData;

    public function updateOwnProfile(
        int $adminId,
        string $name,
        string $email,
        ?string $phone,
        ?string $avatarPath = null,
    ): AdminData;

    public function changePassword(int $adminId, string $newPassword): void;
}
