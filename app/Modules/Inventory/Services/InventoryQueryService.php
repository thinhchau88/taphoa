<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Inventory\DTOs\BatchBalanceData;
use App\Modules\Inventory\DTOs\InventoryTransactionData;
use App\Modules\Inventory\DTOs\StockAvailabilityData;
use App\Modules\Inventory\Models\InventoryBatchBalance;
use App\Modules\Inventory\Models\InventoryStock;
use App\Modules\Inventory\Models\InventoryTransaction;
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;

final class InventoryQueryService implements StockQuery
{
    public function __construct(
        private readonly WarehouseDirectory $warehouses,
        private readonly BusinessTime $time,
    ) {}

    public function availability(int $variantUnitId): StockAvailabilityData
    {
        $warehouseId = $this->warehouses->defaultWarehouseId();
        $stock = InventoryStock::query()
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_unit_id', $variantUnitId)
            ->first();

        if ($stock === null) {
            return new StockAvailabilityData(
                warehouseId: $warehouseId,
                productVariantId: 0,
                productVariantUnitId: $variantUnitId,
                onHandQuantity: 0,
                reservedQuantity: 0,
                availableQuantity: 0,
                totalCost: Money::zero(),
                lastUnitCost: null,
                averageUnitCost: null,
                lastReceivedAt: null,
            );
        }

        return $this->toAvailabilityData($stock);
    }

    /**
     * @return list<StockAvailabilityData>
     */
    public function listStocks(): array
    {
        $warehouseId = $this->warehouses->defaultWarehouseId();

        return InventoryStock::query()
            ->where('warehouse_id', $warehouseId)
            ->orderBy('product_variant_id')
            ->orderBy('product_variant_unit_id')
            ->get()
            ->map(fn (InventoryStock $stock): StockAvailabilityData => $this->toAvailabilityData($stock))
            ->values()
            ->all();
    }

    /**
     * @return list<BatchBalanceData>
     */
    public function listBatchBalances(?int $variantUnitId = null): array
    {
        $warehouseId = $this->warehouses->defaultWarehouseId();

        $query = InventoryBatchBalance::query()
            ->with('batch')
            ->where('warehouse_id', $warehouseId)
            ->orderByDesc('on_hand_quantity')
            ->orderBy('id');

        if ($variantUnitId !== null) {
            $query->where('product_variant_unit_id', $variantUnitId);
        }

        return $query->get()
            ->map(fn (InventoryBatchBalance $balance): BatchBalanceData => $this->toBatchBalanceData($balance))
            ->values()
            ->all();
    }

    /**
     * @return list<InventoryTransactionData>
     */
    public function listTransactions(?int $variantUnitId = null, int $limit = 100): array
    {
        $warehouseId = $this->warehouses->defaultWarehouseId();

        $query = InventoryTransaction::query()
            ->where('warehouse_id', $warehouseId)
            ->orderByDesc('id')
            ->limit($limit);

        if ($variantUnitId !== null) {
            $query->where('product_variant_unit_id', $variantUnitId);
        }

        return $query->get()
            ->map(fn (InventoryTransaction $tx): InventoryTransactionData => new InventoryTransactionData(
                id: $tx->id,
                productVariantId: $tx->product_variant_id,
                productVariantUnitId: $tx->product_variant_unit_id,
                inventoryBatchId: $tx->inventory_batch_id,
                type: $tx->type,
                onHandChange: $tx->on_hand_change,
                reservedChange: $tx->reserved_change,
                costChange: Money::fromDecimal($tx->cost_change),
                onHandAfter: $tx->on_hand_after,
                reservedAfter: $tx->reserved_after,
                totalCostAfter: Money::fromDecimal($tx->total_cost_after),
                sourceType: $tx->source_type,
                sourceId: $tx->source_id,
                reason: $tx->reason,
                occurredAt: $tx->occurred_at,
            ))
            ->values()
            ->all();
    }

    /**
     * @return list<StockAvailabilityData>
     */
    public function lowStockAlerts(int $threshold = 10): array
    {
        $warehouseId = $this->warehouses->defaultWarehouseId();

        return InventoryStock::query()
            ->where('warehouse_id', $warehouseId)
            ->where('available_quantity', '<=', $threshold)
            ->orderBy('available_quantity')
            ->get()
            ->map(fn (InventoryStock $stock): StockAvailabilityData => $this->toAvailabilityData($stock))
            ->values()
            ->all();
    }

    /**
     * @return array{expired: list<BatchBalanceData>, near_expiry: list<BatchBalanceData>}
     */
    public function expiryAlerts(int $nearExpiryDays = 30): array
    {
        $warehouseId = $this->warehouses->defaultWarehouseId();
        $today = $this->time->businessDate();
        $warningDate = $this->time->toDisplay($this->time->now())->addDays($nearExpiryDays)->toDateString();

        $balances = InventoryBatchBalance::query()
            ->with('batch')
            ->where('warehouse_id', $warehouseId)
            ->where('on_hand_quantity', '>', 0)
            ->whereHas('batch', fn ($q) => $q->whereNotNull('expires_on')->where('expires_on', '<=', $warningDate))
            ->get();

        $expired = [];
        $nearExpiry = [];

        foreach ($balances as $balance) {
            $dto = $this->toBatchBalanceData($balance);
            $expiresOn = $balance->batch->expires_on?->toDateString();

            if ($expiresOn !== null && $expiresOn < $today) {
                $expired[] = $dto;
            } else {
                $nearExpiry[] = $dto;
            }
        }

        return [
            'expired' => $expired,
            'near_expiry' => $nearExpiry,
        ];
    }

    private function toAvailabilityData(InventoryStock $stock): StockAvailabilityData
    {
        return new StockAvailabilityData(
            warehouseId: $stock->warehouse_id,
            productVariantId: $stock->product_variant_id,
            productVariantUnitId: $stock->product_variant_unit_id,
            onHandQuantity: $stock->on_hand_quantity,
            reservedQuantity: $stock->reserved_quantity,
            availableQuantity: $stock->available_quantity,
            totalCost: Money::fromDecimal($stock->total_cost),
            lastUnitCost: $stock->last_unit_cost,
            averageUnitCost: $stock->average_unit_cost,
            lastReceivedAt: $stock->last_received_at,
        );
    }

    private function toBatchBalanceData(InventoryBatchBalance $balance): BatchBalanceData
    {
        return new BatchBalanceData(
            balanceId: $balance->id,
            batchId: $balance->inventory_batch_id,
            warehouseId: $balance->warehouse_id,
            productVariantId: $balance->product_variant_id,
            productVariantUnitId: $balance->product_variant_unit_id,
            supplierId: $balance->batch->supplier_id,
            batchCode: $balance->batch->batch_code,
            batchStatus: $balance->batch->status,
            manufacturedOn: $balance->batch->manufactured_on,
            expiresOn: $balance->batch->expires_on,
            receivedAt: $balance->batch->received_at,
            onHandQuantity: $balance->on_hand_quantity,
            reservedQuantity: $balance->reserved_quantity,
            availableQuantity: $balance->availableQuantity(),
            totalCost: Money::fromDecimal($balance->total_cost),
        );
    }
}
