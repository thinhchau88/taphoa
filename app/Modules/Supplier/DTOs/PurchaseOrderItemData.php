<?php

declare(strict_types=1);

namespace App\Modules\Supplier\DTOs;

use App\Shared\Money\Money;

final readonly class PurchaseOrderItemData
{
    public function __construct(
        public int $id,
        public int $purchaseOrderId,
        public int $productVariantId,
        public int $productVariantUnitId,
        public string $unitName,
        public int $conversionFactor,
        public int $quantity,
        public int $basisQuantity,
        public int $receivedBasisQuantity,
        public string $unitCost,
        public Money $lineTotal,
    ) {}
}
