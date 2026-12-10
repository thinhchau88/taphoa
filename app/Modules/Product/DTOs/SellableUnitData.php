<?php

declare(strict_types=1);

namespace App\Modules\Product\DTOs;

final readonly class SellableUnitData
{
    public function __construct(
        public int $variantUnitId,
        public int $productId,
        public string $productName,
        public string $productSlug,
        public int $variantId,
        public ?string $variantName,
        public string $sku,
        public int $unitId,
        public string $unitName,
        public string $unitSymbol,
        public int $conversionFactor,
        public bool $isBasis,
        public bool $isActive,
        public bool $isSellableOnline,
        public bool $isSellablePos,
    ) {}
}
