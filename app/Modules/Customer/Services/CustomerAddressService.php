<?php

declare(strict_types=1);

namespace App\Modules\Customer\Services;

use App\Modules\Customer\Contracts\CustomerAddressBook;
use App\Modules\Customer\DTOs\CustomerAddressData;
use App\Modules\Customer\Models\CustomerAddress;
use Illuminate\Database\ConnectionInterface;

final class CustomerAddressService implements CustomerAddressBook
{
    public function __construct(
        private readonly ConnectionInterface $db,
    ) {}

    /**
     * @return list<CustomerAddressData>
     */
    public function listByCustomer(int $customerId): array
    {
        return CustomerAddress::query()
            ->where('customer_id', $customerId)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get()
            ->map(fn (CustomerAddress $a): CustomerAddressData => $this->toData($a))
            ->values()
            ->all();
    }

    public function findForCustomer(int $customerId, int $addressId): ?CustomerAddressData
    {
        $addr = CustomerAddress::query()
            ->where('customer_id', $customerId)
            ->find($addressId);

        return $addr !== null ? $this->toData($addr) : null;
    }

    /**
     * @param  array{recipient_name: string, phone: string, address_line: string, ward?: string|null, district?: string|null, province?: string|null, is_default?: bool}  $attributes
     */
    public function create(int $customerId, array $attributes): CustomerAddressData
    {
        $addr = $this->db->transaction(function () use ($customerId, $attributes): CustomerAddress {
            $hasAny = CustomerAddress::query()->where('customer_id', $customerId)->exists();
            $makeDefault = (bool) ($attributes['is_default'] ?? ! $hasAny);

            if ($makeDefault) {
                CustomerAddress::query()
                    ->where('customer_id', $customerId)
                    ->update(['is_default' => false]);
            }

            return CustomerAddress::query()->create([
                'customer_id' => $customerId,
                'recipient_name' => trim($attributes['recipient_name']),
                'phone' => trim($attributes['phone']),
                'address_line' => trim($attributes['address_line']),
                'ward' => isset($attributes['ward']) && trim($attributes['ward']) !== '' ? trim($attributes['ward']) : null,
                'district' => isset($attributes['district']) && trim($attributes['district']) !== '' ? trim($attributes['district']) : null,
                'province' => isset($attributes['province']) && trim($attributes['province']) !== '' ? trim($attributes['province']) : null,
                'is_default' => $makeDefault,
            ]);
        });

        return $this->toData($addr);
    }

    public function delete(int $customerId, int $addressId): void
    {
        CustomerAddress::query()
            ->where('customer_id', $customerId)
            ->where('id', $addressId)
            ->delete();
    }

    public function setDefault(int $customerId, int $addressId): void
    {
        $this->db->transaction(function () use ($customerId, $addressId): void {
            $target = CustomerAddress::query()
                ->where('customer_id', $customerId)
                ->findOrFail($addressId);

            CustomerAddress::query()
                ->where('customer_id', $customerId)
                ->update(['is_default' => false]);

            $target->is_default = true;
            $target->save();
        });
    }

    private function toData(CustomerAddress $a): CustomerAddressData
    {
        return new CustomerAddressData(
            id: $a->id,
            customerId: $a->customer_id,
            recipientName: $a->recipient_name,
            phone: $a->phone,
            addressLine: $a->address_line,
            ward: $a->ward,
            district: $a->district,
            province: $a->province,
            isDefault: $a->is_default,
        );
    }
}
