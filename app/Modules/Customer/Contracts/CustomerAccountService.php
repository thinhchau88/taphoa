<?php

declare(strict_types=1);

namespace App\Modules\Customer\Contracts;

use App\Modules\Customer\DTOs\CustomerData;
use App\Modules\Customer\DTOs\CustomerGroupData;
use App\Modules\Customer\Enums\CustomerStatus;

interface CustomerAccountService
{
    public function register(
        string $name,
        string $phone,
        ?string $email,
        string $password,
    ): CustomerData;

    public function updateProfile(
        int $customerId,
        string $name,
        string $phone,
        ?string $email,
    ): CustomerData;

    public function changePassword(int $customerId, string $newPassword): void;

    public function changeGroup(
        int $customerId,
        int $toGroupId,
        int $changedByAdminId,
        string $changedByAdminName,
        string $reason,
    ): CustomerData;

    public function setStatus(
        int $customerId,
        CustomerStatus $status,
        int $actorAdminId,
        string $actorAdminName,
    ): CustomerData;

    public function setCreditEnabled(
        int $customerId,
        bool $enabled,
        int $actorAdminId,
        string $actorAdminName,
    ): CustomerData;

    public function createGroup(
        string $code,
        string $name,
        ?string $description,
        int $defaultPriceListId,
        int $sortOrder = 0,
        ?int $actorAdminId = null,
        ?string $actorAdminName = null,
    ): CustomerGroupData;

    public function updateGroup(
        int $groupId,
        string $name,
        ?string $description,
        int $defaultPriceListId,
        bool $isActive,
        int $sortOrder = 0,
        ?int $actorAdminId = null,
        ?string $actorAdminName = null,
    ): CustomerGroupData;
}
