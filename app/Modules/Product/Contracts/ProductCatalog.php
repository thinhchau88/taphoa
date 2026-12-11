<?php

declare(strict_types=1);

namespace App\Modules\Product\Contracts;

use App\Modules\Product\DTOs\ProductData;
use App\Modules\Product\DTOs\ProductImageData;
use App\Modules\Product\DTOs\ProductVariantData;
use App\Modules\Product\DTOs\SellableUnitData;
use App\Modules\Product\DTOs\UnitData;
use App\Modules\Product\DTOs\VariantUnitData;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ProductCatalog
{
    /**
     * @return list<UnitData>
     */
    public function listUnits(): array;

    /**
     * @param  array{q?: string|null, category_id?: int|null, brand_id?: int|null, status?: string|null, featured?: bool|null}  $filters
     * @return list<ProductData>
     */
    public function listAdmin(array $filters = []): array;

    /**
     * @param  array{q?: string|null, category_id?: int|null, brand_id?: int|null, status?: string|null, featured?: bool|null}  $filters
     * @return LengthAwarePaginator<int, ProductData>
     */
    public function paginateAdmin(array $filters = [], int $perPage = 20): LengthAwarePaginator;

    /**
     * @param  array{q?: string|null, category_id?: int|null, brand_id?: int|null, featured?: bool|null}  $filters
     * @param  int|null  $limit  Caps the rows read; null reads every match (small result sets only).
     * @return list<ProductData>
     */
    public function listStorefront(array $filters = [], ?int $limit = null): array;

    /**
     * One page of active products, ordered in SQL by `$sort` ('newest' or 'featured').
     *
     * @param  array{q?: string|null, category_id?: int|null, brand_id?: int|null, featured?: bool|null}  $filters
     * @return array{items: list<ProductData>, total: int, page: int, per_page: int, last_page: int}
     */
    public function pageStorefront(array $filters, string $sort, int $page, int $perPage): array;

    /** Narrow update of the homepage-featured flag and order; touches nothing else. */
    public function setFeatured(int $productId, bool $featured, int $sortOrder, ?int $actorAdminId = null, ?string $actorName = null): void;

    public function find(int $productId): ?ProductData;

    public function findActiveBySlug(string $slug): ?ProductData;

    public function findSellableUnit(int $variantUnitId): ?SellableUnitData;

    public function findByBarcode(string $barcode): ?SellableUnitData;

    /**
     * @return list<SellableUnitData>
     */
    public function listAllSellableUnits(): array;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createProduct(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): ProductData;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateProduct(int $productId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): ProductData;

    public function deleteProduct(int $productId, ?int $actorAdminId = null, ?string $actorName = null): void;

    public function addImage(int $productId, string $path, ?string $altText = null, bool $isPrimary = false, ?int $variantId = null): ProductImageData;

    public function removeImage(int $productId, int $imageId): void;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createVariant(int $productId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): ProductVariantData;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateVariant(int $productId, int $variantId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): ProductVariantData;

    public function deleteVariant(int $productId, int $variantId, ?int $actorAdminId = null, ?string $actorName = null): void;

    /**
     * @param  array<int, list<int>>  $attributeValueIdsByAttribute  [attributeId => [valueId, ...]]
     * @return list<ProductVariantData>
     */
    public function generateVariants(int $productId, array $attributeValueIdsByAttribute, ?int $defaultUnitId = null, ?int $actorAdminId = null, ?string $actorName = null): array;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function addVariantUnit(int $variantId, array $attributes): VariantUnitData;

    public function addBarcode(int $variantUnitId, string $barcode, bool $isPrimary = false): void;
}
