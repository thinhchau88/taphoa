<?php

declare(strict_types=1);

namespace App\Modules\Inventory\DTOs;

final readonly class ConvertibleBatchOptionData
{
    public function __construct(
        public int $batchId,
        public int $balanceId,
        public string $batchCode,
        public ?string $expiresOn,
        public string $receivedAt,
        public int $onHandQuantity,
        public int $reservedQuantity,
        public int $availableQuantity,
        public string $totalCost,
        public string $unitCost,
        public bool $isFefoRecommended = false,
    ) {}
}
