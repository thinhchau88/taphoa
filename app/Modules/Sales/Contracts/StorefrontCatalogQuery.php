<?php

declare(strict_types=1);

namespace App\Modules\Sales\Contracts;

use App\Modules\Sales\DTOs\StorefrontProductCardData;
use App\Modules\Sales\DTOs\StorefrontProductDetailData;
use App\Modules\Sales\DTOs\WishlistEntryData;

interface StorefrontCatalogQuery
{
    /**
     * @param  array{q?: string|null, category_id?: int|null, brand_id?: int|null, featured?: bool|null}  $filters
     * @param  int|null  $limit  Caps the products read and priced; null prices every match (small result sets only).
     * @return list<StorefrontProductCardData>
     */
    public function listProducts(array $filters = [], ?int $customerId = null, ?int $limit = null): array;

    /**
     * @param  array{
     *     q?: string|null,
     *     category_id?: int|null,
     *     brand_id?: int|null,
     *     price_min?: int|null,
     *     price_max?: int|null,
     *     attribute_value_ids?: list<int>,
     *     featured?: bool|null,
     *     sort?: string|null
     * }  $filters
     * @return array{items: list<StorefrontProductCardData>, total: int, page: int, per_page: int, last_page: int}
     */
    public function filterCatalog(array $filters = [], ?int $customerId = null, int $page = 1, int $perPage = 12): array;

    public function findProductBySlug(string $slug, ?int $customerId = null): ?StorefrontProductDetailData;

    /**
     * @return list<StorefrontProductCardData>
     */
    public function relatedProducts(int $productId, int $categoryId, ?int $customerId = null, int $limit = 4): array;

    /**
     * Hydrate wishlist entries preserving order while safely surfacing inactive/soft-deleted products.
     *
     * @param  list<int>  $productIds
     * @return list<WishlistEntryData>
     */
    public function wishlistEntries(array $productIds, ?int $customerId = null): array;
}
