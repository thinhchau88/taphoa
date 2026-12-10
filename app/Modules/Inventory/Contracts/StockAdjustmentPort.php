<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Contracts;

use App\Modules\Inventory\DTOs\StockAdjustmentData;
use App\Modules\Inventory\Enums\StockAdjustmentType;

interface StockAdjustmentPort
{
    /**
     * @return list<StockAdjustmentData>
     */
    public function listAdjustments(): array;

    public function findAdjustment(int $adjustmentId): ?StockAdjustmentData;

    /**
     * @param  list<array{
     *     variant_unit_id: int,
     *     batch_id?: int|null,
     *     quantity_change: int,
     *     unit_cost?: int|string|null,
     *     new_batch_code?: string|null,
     *     new_expires_on?: string|null,
     *     note?: string|null,
     * }>  $items
     */
    public function createDraft(
        StockAdjustmentType $type,
        string $reason,
        array $items,
        ?string $note = null,
        int $actorAdminId = 1,
    ): StockAdjustmentData;

    public function post(int $adjustmentId, int $actorAdminId, string $actorName): StockAdjustmentData;

    public function cancel(int $adjustmentId): StockAdjustmentData;
}
