<?php

declare(strict_types=1);

namespace App\Modules\Inventory\DTOs;

final readonly class StockConversionItemData
{
    public function __construct(
        public int $id,
        public int $lineNo,
        public int $productVariantId,
        public int $inventoryBatchId,
        public string $batchCode,
        public ?string $expiresOn,
        public int $sourceVariantUnitId,
        public string $sourceUnitName,
        public int $sourceConversionFactor,
        public int $sourceQuantity,
        public int $targetVariantUnitId,
        public string $targetUnitName,
        public int $targetConversionFactor,
        public int $targetQuantity,
        public int $basisQuantity,
        public string $costAmount,
        public int $sourceBalanceId,
        public int $targetBalanceId,
        public ?string $productName = null,
        public ?string $variantName = null,
    ) {}
}
