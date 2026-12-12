<?php

declare(strict_types=1);

namespace App\Modules\Cart\DTOs;

final readonly class CartItemData
{
    public function __construct(
        public int $id,
        public int $productId,
        public int $variantId,
        public int $variantUnitId,
        public string $productName,
        public string $productSlug,
        public ?string $variantName,
        public string $sku,
        public string $unitName,
        public ?string $imageUrl,
        public int $quantity,
        public int $availableQuantity,
        public string $unitPrice,
        public string $lineTotal,
        public bool $isAvailable = true,
        public ?string $originalUnitPrice = null,
        public string $productDiscountAmount = '0.00',
        public ?string $discountLabel = null,
        public ?string $discountEndsAtIso = null,
    ) {}
}
