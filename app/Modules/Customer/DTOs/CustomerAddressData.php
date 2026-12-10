<?php

declare(strict_types=1);

namespace App\Modules\Customer\DTOs;

final readonly class CustomerAddressData
{
    public function __construct(
        public int $id,
        public int $customerId,
        public string $recipientName,
        public string $phone,
        public string $addressLine,
        public ?string $ward,
        public ?string $district,
        public ?string $province,
        public bool $isDefault,
    ) {}

    public function fullAddress(): string
    {
        $parts = array_filter([
            $this->addressLine,
            $this->ward,
            $this->district,
            $this->province,
        ], fn (?string $p): bool => $p !== null && trim($p) !== '');

        return implode(', ', $parts);
    }
}
