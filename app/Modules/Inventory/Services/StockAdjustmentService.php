<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Contracts\StockAdjustmentPort;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Inventory\DTOs\StockAdjustmentData;
use App\Modules\Inventory\Enums\BatchStatus;
use App\Modules\Inventory\Enums\InventoryTransactionType;
use App\Modules\Inventory\Enums\StockAdjustmentStatus;
use App\Modules\Inventory\Enums\StockAdjustmentType;
use App\Modules\Inventory\Events\StockAdjusted;
use App\Modules\Inventory\Events\StockLevelChanged;
use App\Modules\Inventory\Models\InventoryBatch;
use App\Modules\Inventory\Models\InventoryBatchBalance;
use App\Modules\Inventory\Models\InventoryStock;
use App\Modules\Inventory\Models\InventoryTransaction;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockAdjustmentItem;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use App\Shared\Sequences\SequenceGenerator;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Event;

final class StockAdjustmentService implements StockAdjustmentPort
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly WarehouseDirectory $warehouses,
        private readonly ProductCatalog $products,
        private readonly SequenceGenerator $sequences,
        private readonly AuditLogger $audit,
        private readonly BusinessTime $time,
    ) {}

    /**
     * @return list<StockAdjustmentData>
     */
    public function listAdjustments(): array
    {
        return StockAdjustment::query()
            ->orderByDesc('id')
            ->get()
            ->map(fn (StockAdjustment $adj): StockAdjustmentData => $this->toData($adj))
            ->values()
            ->all();
    }

    public function findAdjustment(int $adjustmentId): ?StockAdjustmentData
    {
        $adj = StockAdjustment::query()->find($adjustmentId);

        return $adj ? $this->toData($adj) : null;
    }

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
    ): StockAdjustmentData {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new BusinessException('Vui lòng nhập lý do điều chỉnh kho.', 'inventory.adjustment_reason_required');
        }

        if ($items === []) {
            throw new BusinessException('Phiếu điều chỉnh phải có ít nhất một dòng.', 'inventory.adjustment_empty');
        }

        $warehouseId = $this->warehouses->defaultWarehouseId();

        $adjustment = $this->db->transaction(function () use ($type, $trimmedReason, $items, $note, $actorAdminId, $warehouseId): StockAdjustment {
            $code = $this->sequences->next('STOCK_ADJUSTMENT', 'ADJ');

            $adjustment = StockAdjustment::query()->create([
                'code' => $code,
                'warehouse_id' => $warehouseId,
                'type' => $type,
                'status' => StockAdjustmentStatus::DRAFT,
                'reason' => $trimmedReason,
                'note' => $note,
                'created_by_admin_id' => $actorAdminId,
            ]);

            foreach ($items as $line) {
                $unitId = (int) $line['variant_unit_id'];
                $change = (int) $line['quantity_change'];
                if ($change === 0) {
                    throw new BusinessException('Số lượng điều chỉnh phải khác 0.', 'inventory.adjustment_zero');
                }

                $unit = $this->products->findSellableUnit($unitId);
                if ($unit === null) {
                    throw new BusinessException("Không tìm thấy đơn vị sản phẩm #{$unitId}.", 'inventory.unit_not_found');
                }

                $unitCost = Money::fromDecimal(isset($line['unit_cost']) ? (string) $line['unit_cost'] : '0');

                StockAdjustmentItem::query()->create([
                    'stock_adjustment_id' => $adjustment->id,
                    'product_variant_id' => $unit->variantId,
                    'product_variant_unit_id' => $unitId,
                    'conversion_factor' => $unit->conversionFactor,
                    'inventory_batch_id' => isset($line['batch_id']) ? (int) $line['batch_id'] : null,
                    'quantity_change' => $change,
                    'unit_cost' => bcdiv((string) $unitCost->amount(), '1', 4),
                    'new_batch_code' => isset($line['new_batch_code']) ? (string) $line['new_batch_code'] : null,
                    'new_expires_on' => isset($line['new_expires_on']) && $line['new_expires_on'] !== '' ? (string) $line['new_expires_on'] : null,
                    'note' => isset($line['note']) ? (string) $line['note'] : null,
                ]);
            }

            return $adjustment;
        });

        return $this->toData($adjustment);
    }

    public function post(int $adjustmentId, int $actorAdminId, string $actorName): StockAdjustmentData
    {
        $touchedUnitIds = [];

        $adjustment = $this->db->transaction(function () use ($adjustmentId, $actorAdminId, $actorName, &$touchedUnitIds): StockAdjustment {
            $adjustment = StockAdjustment::query()->with('items')->lockForUpdate()->findOrFail($adjustmentId);

            if ($adjustment->status !== StockAdjustmentStatus::DRAFT) {
                throw new BusinessException('Chỉ có thể xác nhận phiếu điều chỉnh ở trạng thái Nháp.', 'inventory.adjustment_not_draft');
            }

            $now = $this->time->now();
            $warehouseId = $adjustment->warehouse_id;
            $unitIds = $adjustment->items->pluck('product_variant_unit_id')->map(fn ($id): int => (int) $id)->unique()->sort()->values()->all();
            $touchedUnitIds = $unitIds;

            /** @var array<int, InventoryStock> $lockedStocks */
            $lockedStocks = [];
            foreach ($unitIds as $unitId) {
                $itemForUnit = $adjustment->items->firstWhere('product_variant_unit_id', $unitId);
                InventoryStock::query()->firstOrCreate(
                    ['warehouse_id' => $warehouseId, 'product_variant_unit_id' => $unitId],
                    ['product_variant_id' => $itemForUnit->product_variant_id],
                );
                $lockedStocks[$unitId] = InventoryStock::query()
                    ->where('warehouse_id', $warehouseId)
                    ->where('product_variant_unit_id', $unitId)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $totalCostImpact = Money::zero();

            foreach ($adjustment->items as $item) {
                if ($item->inventory_batch_id === null) {
                    if ($item->quantity_change < 0) {
                        throw new BusinessException('Điều chỉnh giảm bắt buộc phải chọn lô hàng cụ thể.', 'inventory.adjustment_batch_required');
                    }

                    $batchCode = $item->new_batch_code ?: sprintf('%s-%d', $adjustment->code, $item->id);
                    $batch = InventoryBatch::query()->create([
                        'warehouse_id' => $warehouseId,
                        'product_variant_id' => $item->product_variant_id,
                        'batch_code' => $batchCode,
                        'source_type' => 'STOCK_ADJUSTMENT',
                        'source_id' => $adjustment->id,
                        'expires_on' => $item->new_expires_on?->toDateString(),
                        'status' => BatchStatus::ACTIVE,
                        'received_at' => $now,
                    ]);

                    $item->inventory_batch_id = $batch->id;
                }

                $balance = InventoryBatchBalance::query()
                    ->where('inventory_batch_id', $item->inventory_batch_id)
                    ->where('product_variant_unit_id', $item->product_variant_unit_id)
                    ->lockForUpdate()
                    ->first();

                if ($balance === null) {
                    if ($item->quantity_change < 0) {
                        throw new BusinessException('Lô hàng được chọn không có tồn kho của đơn vị này.', 'inventory.balance_not_found');
                    }

                    $balance = InventoryBatchBalance::query()->create([
                        'warehouse_id' => $warehouseId,
                        'inventory_batch_id' => $item->inventory_batch_id,
                        'product_variant_id' => $item->product_variant_id,
                        'product_variant_unit_id' => $item->product_variant_unit_id,
                        'conversion_factor' => $item->conversion_factor,
                        'on_hand_quantity' => 0,
                        'reserved_quantity' => 0,
                        'total_cost' => '0.00',
                    ]);
                }

                $qtyBefore = $balance->on_hand_quantity;
                $qtyAfter = $qtyBefore + $item->quantity_change;

                if ($qtyAfter < $balance->reserved_quantity) {
                    throw new BusinessException(
                        "Không thể điều chỉnh giảm xuống dưới số lượng đang giữ ({$balance->reserved_quantity}).",
                        'inventory.adjustment_below_reserved',
                    );
                }

                $balanceCost = Money::fromDecimal($balance->total_cost);
                if ($item->quantity_change < 0) {
                    $qtyOut = abs($item->quantity_change);
                    $costOut = $qtyOut >= $qtyBefore
                        ? $balanceCost
                        : $balanceCost->ratio($qtyOut, $qtyBefore);
                    $costImpact = $costOut->multiply(-1);
                    $txType = $adjustment->type === StockAdjustmentType::EXPIRY_WRITE_OFF
                        ? InventoryTransactionType::WRITE_OFF
                        : InventoryTransactionType::ADJUST_OUT;
                } else {
                    $unitCost = Money::fromDecimal($item->unit_cost);
                    if ($unitCost->isZero() && $qtyBefore > 0) {
                        $unitCost = $balanceCost->ratio(1, $qtyBefore);
                    }
                    $costImpact = $unitCost->multiply($item->quantity_change);
                    $txType = InventoryTransactionType::ADJUST_IN;
                }

                $balance->on_hand_quantity = $qtyAfter;
                $balance->total_cost = $balanceCost->add($costImpact)->toDecimal();
                $balance->save();

                $item->inventory_batch_balance_id = $balance->id;
                $item->quantity_before = $qtyBefore;
                $item->quantity_after = $qtyAfter;
                $item->cost_impact = $costImpact->toDecimal();
                $item->save();

                $totalCostImpact = $totalCostImpact->add($costImpact);

                $stock = $lockedStocks[$item->product_variant_unit_id];
                $stock->on_hand_quantity += $item->quantity_change;
                $stockCost = Money::fromDecimal($stock->total_cost)->add($costImpact);
                $stock->total_cost = $stockCost->toDecimal();
                $stock->average_unit_cost = $stock->on_hand_quantity > 0
                    ? bcdiv((string) $stockCost->amount(), (string) $stock->on_hand_quantity, 4)
                    : null;
                $stock->save();

                InventoryTransaction::query()->create([
                    'warehouse_id' => $warehouseId,
                    'product_variant_id' => $item->product_variant_id,
                    'inventory_batch_id' => (int) $item->inventory_batch_id,
                    'inventory_batch_balance_id' => $balance->id,
                    'product_variant_unit_id' => $item->product_variant_unit_id,
                    'conversion_factor' => $item->conversion_factor,
                    'type' => $txType,
                    'on_hand_change' => $item->quantity_change,
                    'reserved_change' => 0,
                    'basis_quantity_change' => $item->quantity_change * $item->conversion_factor,
                    'cost_change' => $costImpact->toDecimal(),
                    'on_hand_after' => $balance->on_hand_quantity,
                    'reserved_after' => $balance->reserved_quantity,
                    'total_cost_after' => $balance->total_cost,
                    'source_type' => 'STOCK_ADJUSTMENT',
                    'source_id' => $adjustment->id,
                    'source_line_id' => $item->id,
                    'actor_type' => AuditLogger::ACTOR_ADMIN,
                    'actor_id' => $actorAdminId,
                    'reason' => $adjustment->reason,
                    'occurred_at' => $now,
                    'created_at' => $now,
                ]);
            }

            $adjustment->status = StockAdjustmentStatus::POSTED;
            $adjustment->total_cost_impact = $totalCostImpact->toDecimal();
            $adjustment->posted_by_admin_id = $actorAdminId;
            $adjustment->posted_at = $now;
            $adjustment->save();

            $this->audit->record(
                module: 'Inventory',
                action: 'stock_adjustment.posted',
                auditableType: 'STOCK_ADJUSTMENT',
                auditableId: $adjustment->id,
                new: ['code' => $adjustment->code, 'type' => $adjustment->type->value, 'cost_impact' => $totalCostImpact->amount()],
                reason: $adjustment->reason,
                actor: ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $actorAdminId, 'name' => $actorName],
            );

            return $adjustment;
        });

        Event::dispatch(new StockAdjusted($adjustment->id, $adjustment->code));
        Event::dispatch(new StockLevelChanged($touchedUnitIds));

        return $this->toData($adjustment);
    }

    public function cancel(int $adjustmentId): StockAdjustmentData
    {
        $adjustment = $this->db->transaction(function () use ($adjustmentId): StockAdjustment {
            $adjustment = StockAdjustment::query()->lockForUpdate()->findOrFail($adjustmentId);

            if ($adjustment->status !== StockAdjustmentStatus::DRAFT) {
                throw new BusinessException('Chỉ có thể hủy phiếu điều chỉnh ở trạng thái Nháp.', 'inventory.adjustment_cannot_cancel');
            }

            $adjustment->status = StockAdjustmentStatus::CANCELLED;
            $adjustment->save();

            return $adjustment;
        });

        return $this->toData($adjustment);
    }

    private function toData(StockAdjustment $adjustment): StockAdjustmentData
    {
        return new StockAdjustmentData(
            id: $adjustment->id,
            code: $adjustment->code,
            warehouseId: $adjustment->warehouse_id,
            type: $adjustment->type,
            status: $adjustment->status,
            reason: $adjustment->reason,
            totalCostImpact: Money::fromDecimal($adjustment->total_cost_impact),
            postedAt: $adjustment->posted_at,
        );
    }
}
