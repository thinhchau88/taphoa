<?php

declare(strict_types=1);

namespace App\Modules\Pricing\DTOs;

use Carbon\CarbonInterface;

final readonly class PriceQuery
{
    public function __construct(
        public int $variantUnitId,
        public int $quantity = 1,
        public ?int $customerId = null,
        public ?int $customerGroupId = null,
        public ?int $customerPriceListId = null,
        public ?CarbonInterface $at = null,
    ) {}
}
