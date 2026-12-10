<?php

declare(strict_types=1);

namespace App\Modules\Inventory\DTOs;

use App\Shared\Money\Money;
use Carbon\CarbonInterface;

final readonly class StockAvailabilityData
{
    public function __construct(
        public int $warehouseId,
        public int $productVariantId,
        public int $productVariantUnitId,
        public int $onHandQuantity,
        public int $reservedQuantity,
        public int $availableQuantity,
        public Money $totalCost,
        public ?string $lastUnitCost,
        public ?string $averageUnitCost,
        public ?CarbonInterface $lastReceivedAt,
    ) {}
}
