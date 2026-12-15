<?php

declare(strict_types=1);

namespace App\Modules\Inventory\DTOs;

use App\Shared\Money\Money;
use Carbon\CarbonInterface;

final readonly class GoodsReceiptItemData
{
    public function __construct(
        public int $id,
        public int $productVariantId,
        public int $productVariantUnitId,
        public string $productName,
        public ?string $variantName,
        public ?string $sku,
        public string $unitName,
        public int $conversionFactor,
        public int $quantity,
        public int $basisQuantity,
        public Money $unitCost,
        public Money $lineTotal,
        public ?string $batchCode,
        public ?CarbonInterface $manufacturedOn,
        public ?CarbonInterface $expiresOn,
        public ?int $inventoryBatchId,
    ) {}
}
