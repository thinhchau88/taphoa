<?php

declare(strict_types=1);

namespace App\Modules\Pricing\DTOs;

use App\Shared\Money\Money;
use Carbon\CarbonInterface;

final readonly class PriceListItemData
{
    public function __construct(
        public int $id,
        public int $priceListId,
        public int $productVariantUnitId,
        public int $minQuantity,
        public Money $price,
        public CarbonInterface $startsAt,
        public ?CarbonInterface $endsAt,
        public ?string $changeReason,
    ) {}
}
