<?php

declare(strict_types=1);

namespace App\Modules\Customer\Contracts;

use App\Modules\Customer\DTOs\CustomerData;
use App\Modules\Customer\DTOs\CustomerGroupData;
use App\Modules\Customer\DTOs\CustomerGroupHistoryData;
use Illuminate\Pagination\LengthAwarePaginator;

interface CustomerDirectory
{
    public function find(int $customerId): ?CustomerData;

    public function findByIdentifier(string $identifier): ?CustomerData;

    public function walkIn(): CustomerData;

    public function recordLogin(int $customerId): void;

    /**
     * @param  int|null  $limit  Caps the rows read; null reads every match (back-office exports only).
     * @return list<CustomerData>
     */
    public function listAll(?string $search = null, ?int $limit = null): array;

    /**
     * Paginated admin search. `q` matches name, phone, email, code and saved addresses;
     * `address_customer_ids` adds customers found through their order delivery addresses.
     *
     * @param  array{q?: string|null, group_id?: int|null, status?: string|null, address_customer_ids?: list<int>}  $filters
     * @return LengthAwarePaginator<int, CustomerData>
     */
    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator;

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
