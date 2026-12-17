<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Inventory\DTOs\AlternativeUnitAvailabilityData;
use App\Modules\Inventory\DTOs\BatchBalanceData;
use App\Modules\Inventory\DTOs\InventoryTransactionData;
use App\Modules\Inventory\DTOs\StockAvailabilityData;
use App\Modules\Inventory\Enums\BatchStatus;
use App\Modules\Inventory\Models\InventoryBatchBalance;
use App\Modules\Inventory\Models\InventoryStock;
use App\Modules\Inventory\Models\InventoryTransaction;
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;
use App\Shared\Support\TextFolder;
use Illuminate\Support\Facades\DB;
use Throwable;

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

    public function sellableAvailability(int $variantUnitId): int
    {
        if ($variantUnitId <= 0) {
            return 0;
        }

        return $this->sellableAvailabilityMany([$variantUnitId])[$variantUnitId] ?? 0;
    }

    /**
     * @param  list<int>  $variantUnitIds
     * @return array<int, int>
     */
    public function sellableAvailabilityMany(array $variantUnitIds): array
    {
        $unitIds = array_values(array_unique(array_filter(
            array_map('intval', $variantUnitIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($unitIds === []) {
            return [];
        }

        $result = array_fill_keys($unitIds, 0);
        $warehouseId = $this->warehouses->defaultWarehouseId();
        $today = $this->time->businessDate();

        $rows = InventoryBatchBalance::query()
            ->join('inventory_batches', 'inventory_batch_balances.inventory_batch_id', '=', 'inventory_batches.id')
            ->join('product_variants', 'inventory_batch_balances.product_variant_id', '=', 'product_variants.id')
            ->join('products', 'product_variants.product_id', '=', 'products.id')
            ->where('inventory_batch_balances.warehouse_id', $warehouseId)
            ->whereIn('inventory_batch_balances.product_variant_unit_id', $unitIds)
            ->whereColumn('inventory_batch_balances.on_hand_quantity', '>', 'inventory_batch_balances.reserved_quantity')
            ->where('inventory_batches.status', BatchStatus::ACTIVE->value)
            ->where(function ($q) use ($today): void {
                $q->whereNull('inventory_batches.expires_on')
                    ->orWhereRaw(
                        'inventory_batches.expires_on >= DATE_ADD(?, INTERVAL COALESCE(products.min_shelf_life_days, 0) DAY)',
                        [$today],
                    );
            })
            ->groupBy('inventory_batch_balances.product_variant_unit_id')
            ->selectRaw('inventory_batch_balances.product_variant_unit_id as unit_id, SUM(inventory_batch_balances.on_hand_quantity - inventory_batch_balances.reserved_quantity) as sellable_qty')
            ->get();

        foreach ($rows as $row) {
            /** @var object{unit_id: int|string, sellable_qty: int|string} $row */
            $result[(int) $row->unit_id] = max(0, (int) $row->sellable_qty);
        }

        return $result;
    }

    /**
     * @return list<AlternativeUnitAvailabilityData>
     */
    public function alternativeUnitsAvailability(int $variantUnitId): array
    {
        if ($variantUnitId <= 0) {
            return [];
        }

        $variantId = (int) (InventoryBatchBalance::query()
            ->getConnection()
            ->table('product_variant_units')
            ->where('id', $variantUnitId)
            ->value('product_variant_id') ?? 0);

        if ($variantId <= 0) {
            return [];
        }

        $byVariant = $this->sellableUnitsByVariants([$variantId]);

        return array_values(array_filter(
            $byVariant[$variantId] ?? [],
            static fn (AlternativeUnitAvailabilityData $alt): bool => $alt->variantUnitId !== $variantUnitId,
        ));
    }

    /**
     * @param  list<int>  $variantIds
     * @return array<int, list<AlternativeUnitAvailabilityData>>
     */
    public function sellableUnitsByVariants(array $variantIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $variantIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($ids === []) {
            return [];
        }

        $warehouseId = $this->warehouses->defaultWarehouseId();
        $today = $this->time->businessDate();

        $rows = InventoryBatchBalance::query()
            ->join('inventory_batches', 'inventory_batch_balances.inventory_batch_id', '=', 'inventory_batches.id')
            ->join('product_variants', 'inventory_batch_balances.product_variant_id', '=', 'product_variants.id')
            ->join('products', 'product_variants.product_id', '=', 'products.id')
            ->join('product_variant_units', 'inventory_batch_balances.product_variant_unit_id', '=', 'product_variant_units.id')
            ->join('units', 'product_variant_units.unit_id', '=', 'units.id')
            ->where('inventory_batch_balances.warehouse_id', $warehouseId)
            ->whereIn('inventory_batch_balances.product_variant_id', $ids)
            ->whereColumn('inventory_batch_balances.on_hand_quantity', '>', 'inventory_batch_balances.reserved_quantity')
            ->where('inventory_batches.status', BatchStatus::ACTIVE->value)
            ->where(function ($q) use ($today): void {
                $q->whereNull('inventory_batches.expires_on')
                    ->orWhereRaw(
                        'inventory_batches.expires_on >= DATE_ADD(?, INTERVAL COALESCE(products.min_shelf_life_days, 0) DAY)',
                        [$today],
                    );
            })
            ->groupBy(
                'inventory_batch_balances.product_variant_id',
                'inventory_batch_balances.product_variant_unit_id',
                'units.name',
                'units.symbol',
                'product_variant_units.conversion_factor',
            )
            ->orderByDesc('product_variant_units.conversion_factor')
            ->orderBy('inventory_batch_balances.product_variant_unit_id')
            ->selectRaw('
                inventory_batch_balances.product_variant_id as variant_id,
                inventory_batch_balances.product_variant_unit_id as unit_id,
                units.name as unit_name,
                units.symbol as unit_symbol,
                product_variant_units.conversion_factor as conversion_factor,
                SUM(inventory_batch_balances.on_hand_quantity - inventory_batch_balances.reserved_quantity) as sellable_qty
            ')
            ->get();

        /** @var array<int, list<AlternativeUnitAvailabilityData>> $grouped */
        $grouped = [];
        foreach ($rows as $row) {
            /** @var object{variant_id: int|string, unit_id: int|string, unit_name: string, unit_symbol: string, conversion_factor: int|string, sellable_qty: int|string} $row */
            $qty = max(0, (int) $row->sellable_qty);
            if ($qty <= 0) {
                continue;
            }
            $vid = (int) $row->variant_id;
            $grouped[$vid][] = new AlternativeUnitAvailabilityData(
                variantUnitId: (int) $row->unit_id,
                productVariantId: $vid,
                unitName: (string) $row->unit_name,
                unitSymbol: (string) $row->unit_symbol,
                conversionFactor: (int) $row->conversion_factor,
                sellableQuantity: $qty,
            );
        }

        return $grouped;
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
     * @param  list<int>  $variantUnitIds
     * @return array<int, StockAvailabilityData>
     */
    public function stockSummaryByUnits(array $variantUnitIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $variantUnitIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($ids === []) {
            return [];
        }

        $warehouseId = $this->warehouses->defaultWarehouseId();

        /** @var array<int, StockAvailabilityData> $map */
        $map = [];
        $stocks = InventoryStock::query()
            ->where('warehouse_id', $warehouseId)
            ->whereIn('product_variant_unit_id', $ids)
            ->get();

        foreach ($stocks as $stock) {
            $map[$stock->product_variant_unit_id] = $this->toAvailabilityData($stock);
        }

        return $map;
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
    public function listTransactions(
        ?int $variantUnitId = null,
        int $limit = 100,
        ?string $search = null,
        ?string $dateFrom = null,
        ?string $dateTo = null,
    ): array {
        $warehouseId = $this->warehouses->defaultWarehouseId();

        $query = InventoryTransaction::query()
            ->where('warehouse_id', $warehouseId)
            ->orderByDesc('id')
            ->limit($limit);

        if ($variantUnitId !== null) {
            $query->where('product_variant_unit_id', $variantUnitId);
        }

        $trimmedSearch = $search !== null ? trim($search) : '';
        if ($trimmedSearch !== '') {
            $folded = TextFolder::fold($trimmedSearch);
            $matchingUnitIds = DB::table('product_variant_units as pvu')
                ->join('product_variants as pv', 'pv.id', '=', 'pvu.product_variant_id')
                ->join('products as p', 'p.id', '=', 'pv.product_id')
                ->where(function ($sub) use ($trimmedSearch, $folded): void {
                    $sub->where('p.name', 'like', "%{$trimmedSearch}%")
                        ->orWhere('p.search_name', 'like', "%{$folded}%")
                        ->orWhere('pv.sku', 'like', "%{$trimmedSearch}%")
                        ->orWhere('pvu.sku', 'like', "%{$trimmedSearch}%");
                })
                ->pluck('pvu.id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if ($matchingUnitIds === []) {
                return [];
            }

            $query->whereIn('product_variant_unit_id', $matchingUnitIds);
        }

        $trimmedFrom = $dateFrom !== null ? trim($dateFrom) : '';
        $trimmedTo = $dateTo !== null ? trim($dateTo) : '';

        if ($trimmedFrom !== '' && $trimmedTo !== '') {
            try {
                [$startUtc, $endUtc] = $this->time->utcRangeForDates($trimmedFrom, $trimmedTo);
                $query->where('occurred_at', '>=', $startUtc)->where('occurred_at', '<', $endUtc);
            } catch (Throwable) {
                // Ignore malformed date filter gracefully
            }
        } elseif ($trimmedFrom !== '') {
            try {
                [$startUtc] = $this->time->utcRangeForDates($trimmedFrom);
                $query->where('occurred_at', '>=', $startUtc);
            } catch (Throwable) {
                // Ignore malformed date filter gracefully
            }
        } elseif ($trimmedTo !== '') {
            try {
                [, $endUtc] = $this->time->utcRangeForDates($trimmedTo);
                $query->where('occurred_at', '<', $endUtc);
            } catch (Throwable) {
                // Ignore malformed date filter gracefully
            }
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
