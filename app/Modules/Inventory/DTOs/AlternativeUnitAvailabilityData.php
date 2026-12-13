<?php

declare(strict_types=1);

namespace App\Modules\Inventory\DTOs;

final readonly class AlternativeUnitAvailabilityData
{
    public function __construct(
        public int $variantUnitId,
        public int $productVariantId,
        public string $unitName,
        public string $unitSymbol,
        public int $conversionFactor,
        public int $sellableQuantity,
    ) {}
}
