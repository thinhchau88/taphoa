<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Contracts;

use App\Modules\Inventory\DTOs\BatchBalanceData;
use App\Modules\Inventory\DTOs\InventoryTransactionData;
use App\Modules\Inventory\DTOs\StockAvailabilityData;

interface StockQuery
{
    public function availability(int $variantUnitId): StockAvailabilityData;

    /**
     * @return list<StockAvailabilityData>
     */
    public function listStocks(): array;

    /**
     * @return list<BatchBalanceData>
     */
    public function listBatchBalances(?int $variantUnitId = null): array;

    /**
     * @return list<InventoryTransactionData>
     */
    public function listTransactions(?int $variantUnitId = null, int $limit = 100): array;

    /**
     * @return list<StockAvailabilityData>
     */
    public function lowStockAlerts(int $threshold = 10): array;

    /**
     * @return array{expired: list<BatchBalanceData>, near_expiry: list<BatchBalanceData>}
     */
    public function expiryAlerts(int $nearExpiryDays = 30): array;
}
