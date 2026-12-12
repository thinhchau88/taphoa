<?php

declare(strict_types=1);

namespace App\Modules\Inventory\DTOs;

final readonly class StockConversionData
{
    /**
     * @param  list<StockConversionItemData>  $items
     */
    public function __construct(
        public int $id,
        public string $code,
        public int $warehouseId,
        public string $reason,
        public ?string $note,
        public ?int $orderId,
        public ?int $reversesConversionId,
        public ?string $reversesConversionCode,
        public ?int $reversedByConversionId,
        public ?string $reversedByConversionCode,
        public ?string $idempotencyKey,
        public string $totalCostMoved,
        public int $createdByAdminId,
        public ?string $createdByAdminName,
        public string $convertedAt,
        public array $items = [],
        public bool $canReverse = false,
    ) {}
}
