<?php

declare(strict_types=1);

namespace App\Modules\Order\DTOs;

final readonly class OrderItemAllocationData
{
    public function __construct(
        public int $id,
        public int $orderItemId,
        public int $inventoryBatchId,
        public int $inventoryBatchBalanceId,
        public int $quantity,
        public string $unitCost,
        public string $totalCost,
    ) {}
}
