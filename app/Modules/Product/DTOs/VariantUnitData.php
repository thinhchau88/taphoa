<?php

declare(strict_types=1);

namespace App\Modules\Product\DTOs;

/**
 * @param  list<string>  $barcodes
 */
final readonly class VariantUnitData
{
    /**
     * @param  list<string>  $barcodes
     */
    public function __construct(
        public int $id,
        public int $productVariantId,
        public int $unitId,
        public string $unitCode,
        public string $unitName,
        public string $unitSymbol,
        public int $conversionFactor,
        public bool $isBasis,
        public ?string $sku,
        public bool $isSellableOnline,
        public bool $isSellablePos,
        public bool $isPurchasable,
        public bool $isActive,
        public array $barcodes = [],
        public int $sortOrder = 0,
    ) {}
}
