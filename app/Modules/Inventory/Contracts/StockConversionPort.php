<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Contracts;

use App\Modules\Inventory\DTOs\ConvertibleBatchOptionData;
use App\Modules\Inventory\DTOs\StockConversionData;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface StockConversionPort
{
    /**
     * @param  array{q?: string|null, from?: string|null, to?: string|null, type?: string|null}  $filters
     * @return LengthAwarePaginator<int, StockConversionData>
     */
    public function paginateConversions(array $filters = [], int $perPage = 20): LengthAwarePaginator;

    public function findConversion(int $conversionId): ?StockConversionData;

    /**
     * List variants that have at least two configured packaging units (eligible for conversion).
     *
     * @return list<array{
     *     variant_id: int,
     *     product_name: string,
     *     variant_name: string|null,
     *     sku: string,
     *     units: list<array{id: int, name: string, symbol: string, factor: int, is_active: bool}>
     * }>
     */
    public function listConvertibleVariants(int $limit = 300): array;

    /**
     * List ACTIVE batches with available stock in the given source unit, ordered in FEFO order.
     *
     * @return list<ConvertibleBatchOptionData>
     */
    public function listConvertibleBatches(int $variantId, int $sourceUnitId): array;

    /**
     * @param  list<array{
     *     batch_id: int,
     *     source_variant_unit_id: int,
     *     target_variant_unit_id: int,
     *     source_quantity: int,
     * }>  $lines
     */
    public function convert(
        array $lines,
        string $reason,
        int $actorAdminId,
        string $actorName,
        ?string $note = null,
        ?int $orderId = null,
        ?string $idempotencyKey = null,
    ): StockConversionData;

    public function reverse(
        int $conversionId,
        string $reason,
        int $actorAdminId,
        string $actorName,
        ?string $idempotencyKey = null,
    ): StockConversionData;
}
