<?php

declare(strict_types=1);

namespace App\Modules\POS\DTOs;

final readonly class PosProductItemData
{
    public function __construct(
        public int $productId,
        public int $variantId,
        public int $variantUnitId,
        public string $productName,
        public ?string $variantName,
        public string $sku,
        public string $unitName,
        public int $categoryId,
        public string $categoryName,
        public ?string $imageUrl,
        public int $availableQuantity,
        public ?string $unitPrice,
        public bool $hasPrice,
        public int $conversionFactor = 1,
        public bool $hasConvertibleStock = false,
    ) {}
}
