<?php

declare(strict_types=1);

namespace App\Modules\Inventory\DTOs;

use App\Modules\Inventory\Enums\BatchStatus;
use App\Shared\Money\Money;
use Carbon\CarbonInterface;

final readonly class BatchBalanceData
{
    public function __construct(
        public int $balanceId,
        public int $batchId,
        public int $warehouseId,
        public int $productVariantId,
        public int $productVariantUnitId,
        public ?int $supplierId,
        public string $batchCode,
        public BatchStatus $batchStatus,
        public ?CarbonInterface $manufacturedOn,
        public ?CarbonInterface $expiresOn,
        public CarbonInterface $receivedAt,
        public int $onHandQuantity,
        public int $reservedQuantity,
        public int $availableQuantity,
        public Money $totalCost,
    ) {}
}
