<?php

declare(strict_types=1);

namespace App\Modules\Sales\DTOs;

use App\Modules\Pricing\DTOs\ResolvedPrice;
use App\Modules\Product\DTOs\ProductData;

final readonly class StorefrontProductCardData
{
    public function __construct(
        public ProductData $product,
        public ?int $defaultVariantUnitId,
        public ResolvedPrice $price,
        public bool $isInStock = false,
    ) {}
}
