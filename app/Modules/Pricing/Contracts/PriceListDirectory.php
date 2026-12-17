<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Contracts;

use App\Modules\Pricing\DTOs\PriceListData;
use App\Modules\Pricing\DTOs\PriceListItemData;
use Carbon\CarbonInterface;

interface PriceListDirectory
{
    /**
     * @return list<PriceListData>
     */
    public function listAll(): array;

    /**
     * @return list<PriceListData>
     */
    public function listActive(): array;

    public function find(int $priceListId): ?PriceListData;

    /**
     * @return list<PriceListItemData>
     */
    public function listCurrentItems(int $priceListId): array;

    /**
     * Batched current (non-expired) price list items grouped by product_variant_unit_id across all price lists.
     *
     * @param  list<int>  $variantUnitIds
     * @return array<int, list<PriceListItemData>>
     */
    public function listCurrentItemsForUnits(array $variantUnitIds): array;

    /**
     * @return list<PriceListItemData>
     */
    public function listHistoryForUnit(int $priceListId, int $variantUnitId): array;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createPriceList(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): PriceListData;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updatePriceList(int $priceListId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): PriceListData;

    public function setPrice(
        int $priceListId,
        int $variantUnitId,
        int $minQuantity,
        int $priceAmount,
        ?CarbonInterface $startsAt = null,
        ?CarbonInterface $endsAt = null,
        ?string $reason = null,
        ?int $actorAdminId = null,
        ?string $actorName = null,
    ): PriceListItemData;
}
