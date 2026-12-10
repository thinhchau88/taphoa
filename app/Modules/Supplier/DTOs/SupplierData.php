<?php

declare(strict_types=1);

namespace App\Modules\Supplier\DTOs;

final readonly class SupplierData
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public ?string $contactName,
        public ?string $phone,
        public ?string $email,
        public ?string $taxCode,
        public ?string $address,
        public ?string $note,
        public bool $isActive,
    ) {}
}
