<?php

declare(strict_types=1);

namespace App\Modules\Order\DTOs;

final readonly class CreateOrderItemInput
{
    /**
     * @param  array<string, string>|null  $variantAttributes
     */
    public function __construct(
        public int $productId,
        public int $productVariantId,
        public int $productVariantUnitId,
        public string $sku,
        public ?string $barcode,
        public string $productName,
        public string $variantName,
        public ?array $variantAttributes,
        public string $unitName,
        public int $conversionFactor,
        public ?int $priceListId,
        public int $quantity,
        public string $unitPrice,
        public string $discountAmount,
        public string $orderDiscountAllocated,
        public string $lineTotal,
        public string $netAmount,
        public string $unitCost = '0.0000',
        public string $costTotal = '0.00',
    ) {}
}
