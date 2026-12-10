<?php

declare(strict_types=1);

namespace App\Modules\Inventory\DTOs;

use App\Modules\Inventory\Enums\InventoryTransactionType;
use App\Shared\Money\Money;
use Carbon\CarbonInterface;

final readonly class InventoryTransactionData
{
    public function __construct(
        public int $id,
        public int $productVariantId,
        public int $productVariantUnitId,
        public int $inventoryBatchId,
        public InventoryTransactionType $type,
        public int $onHandChange,
        public int $reservedChange,
        public Money $costChange,
        public int $onHandAfter,
        public int $reservedAfter,
        public Money $totalCostAfter,
        public string $sourceType,
        public int $sourceId,
        public ?string $reason,
        public CarbonInterface $occurredAt,
    ) {}
}
