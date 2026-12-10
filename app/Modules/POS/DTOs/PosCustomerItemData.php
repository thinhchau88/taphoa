<?php

declare(strict_types=1);

namespace App\Modules\POS\DTOs;

final readonly class PosCustomerItemData
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public ?string $phone,
        public int $customerGroupId,
        public string $customerGroupCode,
        public string $customerGroupName,
        public int $effectivePriceListId,
        public string $effectivePriceListName,
        public bool $isWalkIn,
        public bool $creditEnabled,
        public string $outstandingDebt,
    ) {}
}
