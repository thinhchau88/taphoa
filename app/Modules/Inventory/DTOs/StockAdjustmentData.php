<?php

declare(strict_types=1);

namespace App\Modules\Inventory\DTOs;

use App\Modules\Inventory\Enums\StockAdjustmentStatus;
use App\Modules\Inventory\Enums\StockAdjustmentType;
use App\Shared\Money\Money;
use Carbon\CarbonInterface;

final readonly class StockAdjustmentData
{
    public function __construct(
        public int $id,
        public string $code,
        public int $warehouseId,
        public StockAdjustmentType $type,
        public StockAdjustmentStatus $status,
        public string $reason,
        public Money $totalCostImpact,
        public ?CarbonInterface $postedAt,
    ) {}
}
