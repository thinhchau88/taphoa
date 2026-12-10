<?php

declare(strict_types=1);

namespace App\Modules\Sales\DTOs;

final readonly class SaleQuoteLineData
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
        public int $availableQuantity,
    ) {}
}
