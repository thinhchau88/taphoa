<?php

declare(strict_types=1);

namespace App\Modules\Customer\Contracts;

use App\Modules\Customer\DTOs\CustomerAddressData;

interface CustomerAddressBook
{
    /**
     * @return list<CustomerAddressData>
     */
    public function listByCustomer(int $customerId): array;

    public function findForCustomer(int $customerId, int $addressId): ?CustomerAddressData;

    /**
     * @param  array{recipient_name: string, phone: string, address_line: string, ward?: string|null, district?: string|null, province?: string|null, is_default?: bool}  $attributes
     */
    public function create(int $customerId, array $attributes): CustomerAddressData;

    public function delete(int $customerId, int $addressId): void;

    public function setDefault(int $customerId, int $addressId): void;
}
