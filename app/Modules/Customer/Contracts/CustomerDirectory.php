<?php

declare(strict_types=1);

namespace App\Modules\Customer\Contracts;

use App\Modules\Customer\DTOs\CustomerData;
use App\Modules\Customer\DTOs\CustomerGroupData;
use App\Modules\Customer\DTOs\CustomerGroupHistoryData;

interface CustomerDirectory
{
    public function find(int $customerId): ?CustomerData;

    public function findByIdentifier(string $identifier): ?CustomerData;

    public function walkIn(): CustomerData;

    public function recordLogin(int $customerId): void;

    /**
     * @return list<CustomerData>
     */
    public function listAll(?string $search = null): array;

    /**
     * @return list<CustomerGroupData>
     */
    public function listGroups(): array;

    public function findGroup(int $groupId): ?CustomerGroupData;

    public function registrationDefaultGroup(): CustomerGroupData;

    /**
     * @return list<CustomerGroupHistoryData>
     */
    public function groupHistory(int $customerId): array;
}
