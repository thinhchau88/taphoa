<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Events;

final readonly class PriceChanged
{
    public function __construct(
        public int $priceListId,
        public int $variantUnitId,
    ) {}
}
