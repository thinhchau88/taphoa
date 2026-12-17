<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Contracts;

use App\Modules\Inventory\DTOs\AlternativeUnitAvailabilityData;
use App\Modules\Inventory\DTOs\BatchBalanceData;
use App\Modules\Inventory\DTOs\InventoryTransactionData;
use App\Modules\Inventory\DTOs\StockAvailabilityData;

interface StockQuery
{
    public function availability(int $variantUnitId): StockAvailabilityData;

    /**
     * Actual sellable quantity for ONE exact selling unit in the default warehouse.
     * Excludes BLOCKED/EXPIRED/DEPLETED batches, reserved stock, expired batches, and batches
     * violating the product's min_shelf_life_days. Never converts stock from another selling unit.
     */
    public function sellableAvailability(int $variantUnitId): int;

    /**
     * Batched sellable quantity lookup keyed by product_variant_unit_id (0 when none).
     * Queries strictly the exact product_variant_unit_id rows (zero automatic unit conversion).
     *
     * @param  list<int>  $variantUnitIds
     * @return array<int, int>
     */
    public function sellableAvailabilityMany(array $variantUnitIds): array;

    /**
     * Sellable stock available in OTHER packaging units of the same product variant (zero automatic conversion).
     *
     * @return list<AlternativeUnitAvailabilityData>
     */
    public function alternativeUnitsAvailability(int $variantUnitId): array;

    /**
     * Batched sellable stock per packaging unit grouped by product_variant_id (only units with sellableQuantity > 0).
     *
     * @param  list<int>  $variantIds
     * @return array<int, list<AlternativeUnitAvailabilityData>>
     */
    public function sellableUnitsByVariants(array $variantIds): array;

    /**
     * @return list<StockAvailabilityData>
     */
    public function listStocks(): array;

    /**
     * Batched stock summary lookup keyed by product_variant_unit_id in the default warehouse (1 SQL query).
     *
     * @param  list<int>  $variantUnitIds
     * @return array<int, StockAvailabilityData>
     */
    public function stockSummaryByUnits(array $variantUnitIds): array;

    /**
     * @return list<BatchBalanceData>
     */
    public function listBatchBalances(?int $variantUnitId = null): array;

    /**
     * @return list<InventoryTransactionData>
     */
    public function listTransactions(
        ?int $variantUnitId = null,
        int $limit = 100,
        ?string $search = null,
        ?string $dateFrom = null,
        ?string $dateTo = null,
    ): array;

    /**
     * @return list<StockAvailabilityData>
     */
    public function lowStockAlerts(int $threshold = 10): array;

    /**
     * @return array{expired: list<BatchBalanceData>, near_expiry: list<BatchBalanceData>}
     */
    public function expiryAlerts(int $nearExpiryDays = 30): array;
}
