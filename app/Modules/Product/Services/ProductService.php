<?php

declare(strict_types=1);

namespace App\Modules\Product\Services;

use App\Modules\Brand\Contracts\BrandCatalog;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Product\Contracts\AttributeCatalog;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\DTOs\ProductData;
use App\Modules\Product\DTOs\ProductImageData;
use App\Modules\Product\DTOs\ProductVariantData;
use App\Modules\Product\DTOs\RelatedProductLinkData;
use App\Modules\Product\DTOs\SellableUnitData;
use App\Modules\Product\DTOs\UnitData;
use App\Modules\Product\DTOs\VariantUnitData;
use App\Modules\Product\Enums\ProductStatus;
use App\Modules\Product\Enums\ProductType;
use App\Modules\Product\Enums\VariantStatus;
use App\Modules\Product\Events\ProductChanged;
use App\Modules\Product\Events\VariantChanged;
use App\Modules\Product\Models\AttributeValue;
use App\Modules\Product\Models\Product;
use App\Modules\Product\Models\ProductBarcode;
use App\Modules\Product\Models\ProductImage;
use App\Modules\Product\Models\ProductRelation;
use App\Modules\Product\Models\ProductVariant;
use App\Modules\Product\Models\ProductVariantAttributeValue;
use App\Modules\Product\Models\ProductVariantUnit;
use App\Modules\Product\Models\Unit;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Support\BusinessTime;
use App\Shared\Support\TextFolder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ProductService implements ProductCatalog
{
    /** @var array{category: array<int, array{value: mixed}>, brand: array<int, array{value: mixed}>}|null */
    private ?array $lookups = null;

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly CategoryCatalog $categories,
        private readonly BrandCatalog $brands,
        private readonly AttributeCatalog $attributes,
        private readonly AuditLogger $audit,
        private readonly BusinessTime $time,
    ) {}

    /**
     * @return list<UnitData>
     */
    public function listUnits(): array
    {
        return Unit::query()
            ->orderBy('id')
            ->get()
            ->map(fn (Unit $unit): UnitData => new UnitData(
                id: $unit->id,
                code: $unit->code,
                name: $unit->name,
                symbol: $unit->symbol,
            ))
            ->values()
            ->all();
    }

    /**
     * @param  array{q?: string|null, category_id?: int|null, brand_id?: int|null, status?: string|null, featured?: bool|null}  $filters
     * @return list<ProductData>
     */
    public function listAdmin(array $filters = []): array
    {
        $query = Product::query()
            ->with($this->eagerRelations())
            ->orderByDesc('id');

        $this->applyFilters($query, $filters);

        return $this->mapProducts($query->get());
    }

    /**
     * One page of the admin product list (the full table is never loaded).
     *
     * @param  array{q?: string|null, category_id?: int|null, brand_id?: int|null, status?: string|null, featured?: bool|null}  $filters
     * @return LengthAwarePaginator<int, ProductData>
     */
    public function paginateAdmin(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = Product::query()
            ->with($this->eagerRelations())
            ->orderByDesc('id');

        $this->applyFilters($query, $filters);

        $page = $query->paginate(max(1, min($perPage, 100)))->withQueryString();

        return $page->setCollection(collect($this->mapProducts($page->items())));
    }

    /**
     * @param  array{q?: string|null, category_id?: int|null, brand_id?: int|null, featured?: bool|null}  $filters
     * @return list<ProductData>
     */
    public function listStorefront(array $filters = [], ?int $limit = null): array
    {
        $query = $this->storefrontQuery($filters)
            ->with($this->eagerRelations())
            ->orderByDesc('is_featured')
            ->orderBy('featured_sort_order')
            ->orderByDesc('id');

        if ($limit !== null) {
            $query->limit(max(1, $limit));
        }

        return $this->mapProducts($query->get());
    }

    /**
     * One page of the storefront catalogue, ordered in SQL. `$sort` is 'newest' (id desc) or 'featured'
     * (featured first, then the shop's featured order, then newest).
     *
     * @param  array{q?: string|null, category_id?: int|null, brand_id?: int|null, featured?: bool|null}  $filters
     * @return array{items: list<ProductData>, total: int, page: int, per_page: int, last_page: int}
     */
    public function pageStorefront(array $filters, string $sort, int $page, int $perPage): array
    {
        $perPage = max(1, min($perPage, 100));
        $total = $this->storefrontQuery($filters)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $current = max(1, min($page, $lastPage));

        $query = $this->storefrontQuery($filters)->with($this->eagerRelations());
        if ($sort === 'featured') {
            $query->orderByDesc('is_featured')->orderBy('featured_sort_order')->orderByDesc('id');
        } else {
            $query->orderByDesc('id');
        }

        return [
            'items' => $this->mapProducts($query->forPage($current, $perPage)->get()),
            'total' => $total,
            'page' => $current,
            'per_page' => $perPage,
            'last_page' => $lastPage,
        ];
    }

    /**
     * @param  array{q?: string|null, category_id?: int|null, brand_id?: int|null, featured?: bool|null}  $filters
     * @return Builder<Product>
     */
    private function storefrontQuery(array $filters): Builder
    {
        $query = Product::query()
            ->where('status', ProductStatus::ACTIVE->value)
            ->whereHas('variants', fn ($q) => $q->where('status', VariantStatus::ACTIVE->value));

        $this->applyFilters($query, $filters);

        return $query;
    }

    public function setFeatured(int $productId, bool $featured, int $sortOrder, ?int $actorAdminId = null, ?string $actorName = null): void
    {
        $this->db->transaction(function () use ($productId, $featured, $sortOrder, $actorAdminId, $actorName): void {
            $product = Product::query()->lockForUpdate()->findOrFail($productId);
            $old = ['is_featured' => $product->is_featured, 'featured_sort_order' => $product->featured_sort_order];
            $product->is_featured = $featured;
            $product->featured_sort_order = $sortOrder;
            $product->save();

            $this->audit->record(
                module: 'Product',
                action: 'product.featured_changed',
                auditableType: 'PRODUCT',
                auditableId: $product->id,
                old: $old,
                new: ['is_featured' => $featured, 'featured_sort_order' => $sortOrder],
                actor: $this->actor($actorAdminId, $actorName),
            );
        });
    }

    public function find(int $productId): ?ProductData
    {
        $product = Product::query()->with($this->eagerRelations())->find($productId);

        return $product ? $this->toProductData($product) : null;
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, array{product: ProductData, isSoftDeleted: bool}>
     */
    public function findManyWithTrashed(array $productIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $models = Product::withTrashed()
            ->whereIn('id', $ids)
            ->with($this->eagerRelations())
            ->get();

        $dtos = $this->mapProducts($models);
        $byId = [];
        foreach ($models as $idx => $model) {
            if (isset($dtos[$idx])) {
                $byId[$model->id] = [
                    'product' => $dtos[$idx],
                    'isSoftDeleted' => $model->trashed(),
                ];
            }
        }

        return $byId;
    }

    public function findActiveBySlug(string $slug): ?ProductData
    {
        $product = Product::query()
            ->with($this->eagerRelations())
            ->where('slug', $slug)
            ->where('status', ProductStatus::ACTIVE->value)
            ->first();

        return $product ? $this->toProductData($product) : null;
    }

    public function findSellableUnit(int $variantUnitId): ?SellableUnitData
    {
        $unit = ProductVariantUnit::query()
            ->with(['unit', 'variant.product'])
            ->whereHas('variant', fn ($q) => $q->whereHas('product'))
            ->find($variantUnitId);

        if ($unit === null) {
            return null;
        }

        return $this->toSellableUnitData($unit);
    }

    public function findByBarcode(string $barcode): ?SellableUnitData
    {
        $barcodeRow = ProductBarcode::query()
            ->with(['variantUnit.unit', 'variantUnit.variant.product'])
            ->where('barcode', trim($barcode))
            ->whereHas('variantUnit.variant', fn ($q) => $q->whereHas('product'))
            ->first();

        if ($barcodeRow === null) {
            return null;
        }

        return $this->toSellableUnitData($barcodeRow->variantUnit);
    }

    /**
     * @return list<SellableUnitData>
     */
    public function listAllSellableUnits(): array
    {
        return ProductVariantUnit::query()
            ->with(['unit', 'variant.product'])
            ->where('is_active', true)
            ->whereHas('variant', fn ($q) => $q->whereHas('product'))
            ->orderBy('id')
            ->get()
            ->map(fn (ProductVariantUnit $unit): SellableUnitData => $this->toSellableUnitData($unit))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createProduct(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): ProductData
    {
        $product = $this->db->transaction(function () use ($attributes, $actorAdminId, $actorName): Product {
            $name = trim((string) $attributes['name']);
            $slug = $this->resolveSlug($attributes['slug'] ?? null, $name);
            $status = ProductStatus::from((string) ($attributes['status'] ?? ProductStatus::DRAFT->value));
            $type = ProductType::from((string) ($attributes['product_type'] ?? ProductType::SIMPLE->value));

            $product = Product::query()->create([
                'category_id' => (int) $attributes['category_id'],
                'brand_id' => isset($attributes['brand_id']) && $attributes['brand_id'] !== '' ? (int) $attributes['brand_id'] : null,
                'name' => $name,
                'slug' => $slug,
                'search_name' => TextFolder::fold($name),
                'short_description' => isset($attributes['short_description']) ? (string) $attributes['short_description'] : null,
                'description' => isset($attributes['description']) ? (string) $attributes['description'] : null,
                'product_type' => $type,
                'track_expiry' => (bool) ($attributes['track_expiry'] ?? true),
                'min_shelf_life_days' => (int) ($attributes['min_shelf_life_days'] ?? 0),
                'near_expiry_warning_days' => isset($attributes['near_expiry_warning_days']) && $attributes['near_expiry_warning_days'] !== ''
                    ? (int) $attributes['near_expiry_warning_days']
                    : null,
                'is_returnable' => (bool) ($attributes['is_returnable'] ?? true),
                'status' => $status,
                'is_featured' => (bool) ($attributes['is_featured'] ?? false),
                'published_at' => $status === ProductStatus::ACTIVE ? $this->time->now() : null,
                'meta_title' => isset($attributes['meta_title']) ? (string) $attributes['meta_title'] : null,
                'meta_description' => isset($attributes['meta_description']) ? (string) $attributes['meta_description'] : null,
                'created_by_admin_id' => $actorAdminId,
            ]);

            // Every product must have at least one sellable variant, including a default variant for simple products.
            $sku = trim((string) ($attributes['sku'] ?? ''));
            if ($sku === '') {
                $sku = 'SP-'.$product->id.'-DEF';
            }

            $this->createVariantRecord(
                product: $product,
                sku: $sku,
                name: null,
                attributeValueIds: [],
                isDefault: true,
                unitId: isset($attributes['unit_id']) && $attributes['unit_id'] !== '' ? (int) $attributes['unit_id'] : null,
                barcode: isset($attributes['barcode']) && trim((string) $attributes['barcode']) !== '' ? trim((string) $attributes['barcode']) : null,
                weightGrams: isset($attributes['weight_grams']) && $attributes['weight_grams'] !== '' ? (int) $attributes['weight_grams'] : null,
            );

            $this->audit->record(
                module: 'Product',
                action: 'product.created',
                auditableType: 'PRODUCT',
                auditableId: $product->id,
                new: ['name' => $product->name, 'slug' => $product->slug, 'status' => $product->status->value],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $product;
        });

        Event::dispatch(new ProductChanged($product->id, 'created'));
        $product->load($this->eagerRelations());

        return $this->toProductData($product);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateProduct(int $productId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): ProductData
    {
        $product = $this->db->transaction(function () use ($productId, $attributes, $actorAdminId, $actorName): Product {
            $product = Product::query()->lockForUpdate()->findOrFail($productId);
            $name = trim((string) $attributes['name']);
            $slug = $this->resolveSlug($attributes['slug'] ?? null, $name, $product->id);
            $status = ProductStatus::from((string) ($attributes['status'] ?? $product->status->value));

            $old = ['name' => $product->name, 'slug' => $product->slug, 'status' => $product->status->value];

            $product->category_id = (int) $attributes['category_id'];
            $product->brand_id = isset($attributes['brand_id']) && $attributes['brand_id'] !== '' ? (int) $attributes['brand_id'] : null;
            $product->name = $name;
            $product->slug = $slug;
            $product->search_name = TextFolder::fold($name);
            $product->short_description = isset($attributes['short_description']) ? (string) $attributes['short_description'] : null;
            $product->description = isset($attributes['description']) ? (string) $attributes['description'] : null;
            $product->track_expiry = (bool) ($attributes['track_expiry'] ?? $product->track_expiry);
            $product->min_shelf_life_days = (int) ($attributes['min_shelf_life_days'] ?? $product->min_shelf_life_days);
            $product->near_expiry_warning_days = isset($attributes['near_expiry_warning_days']) && $attributes['near_expiry_warning_days'] !== ''
                ? (int) $attributes['near_expiry_warning_days']
                : null;
            $product->is_returnable = (bool) ($attributes['is_returnable'] ?? $product->is_returnable);
            $product->status = $status;
            $product->is_featured = (bool) ($attributes['is_featured'] ?? $product->is_featured);
            if ($status === ProductStatus::ACTIVE && $product->published_at === null) {
                $product->published_at = $this->time->now();
            }
            $product->meta_title = isset($attributes['meta_title']) ? (string) $attributes['meta_title'] : null;
            $product->meta_description = isset($attributes['meta_description']) ? (string) $attributes['meta_description'] : null;
            $product->save();

            $this->audit->record(
                module: 'Product',
                action: 'product.updated',
                auditableType: 'PRODUCT',
                auditableId: $product->id,
                old: $old,
                new: ['name' => $product->name, 'slug' => $product->slug, 'status' => $product->status->value],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $product;
        });

        Event::dispatch(new ProductChanged($product->id, 'updated'));
        $product->load($this->eagerRelations());

        return $this->toProductData($product);
    }

    public function deleteProduct(int $productId, ?int $actorAdminId = null, ?string $actorName = null): void
    {
        $this->db->transaction(function () use ($productId, $actorAdminId, $actorName): void {
            $product = Product::query()->lockForUpdate()->findOrFail($productId);

            $old = ['name' => $product->name, 'slug' => $product->slug];
            $product->status = ProductStatus::INACTIVE;
            $product->save();
            $product->delete();

            $this->audit->record(
                module: 'Product',
                action: 'product.deleted',
                auditableType: 'PRODUCT',
                auditableId: $productId,
                old: $old,
                actor: $this->actor($actorAdminId, $actorName),
            );
        });

        Event::dispatch(new ProductChanged($productId, 'deleted'));
    }

    public function addImage(int $productId, string $path, ?string $altText = null, bool $isPrimary = false, ?int $variantId = null): ProductImageData
    {
        $image = $this->db->transaction(function () use ($productId, $path, $altText, $isPrimary, $variantId): ProductImage {
            Product::query()->lockForUpdate()->findOrFail($productId);

            $existing = ProductImage::query()
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->get();

            if ($existing->isEmpty()) {
                $isPrimary = true;
                $nextSort = 0;
            } else {
                if ($isPrimary) {
                    ProductImage::query()->where('product_id', $productId)->update(['is_primary' => false]);
                }
                $maxSort = (int) $existing->max('sort_order');
                $nextSort = $maxSort + 1;
            }

            return ProductImage::query()->create([
                'product_id' => $productId,
                'product_variant_id' => $variantId,
                'path' => $path,
                'alt_text' => $altText,
                'sort_order' => $nextSort,
                'is_primary' => $isPrimary,
            ]);
        });

        return $this->toImageData($image);
    }

    public function setPrimaryImage(int $productId, int $imageId): ProductImageData
    {
        $image = $this->db->transaction(function () use ($productId, $imageId): ProductImage {
            Product::query()->lockForUpdate()->findOrFail($productId);

            $target = ProductImage::query()
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->findOrFail($imageId);

            ProductImage::query()
                ->where('product_id', $productId)
                ->where('id', '!=', $target->id)
                ->update(['is_primary' => false]);

            $target->is_primary = true;
            $target->save();

            return $target;
        });

        return $this->toImageData($image);
    }

    /**
     * @param  list<int>  $orderedImageIds
     */
    public function reorderImages(int $productId, array $orderedImageIds): void
    {
        $this->db->transaction(function () use ($productId, $orderedImageIds): void {
            Product::query()->lockForUpdate()->findOrFail($productId);

            $existing = ProductImage::query()
                ->where('product_id', $productId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($existing->isEmpty()) {
                return;
            }

            $finalOrder = [];
            foreach ($orderedImageIds as $id) {
                $id = (int) $id;
                if ($existing->has($id) && ! in_array($id, $finalOrder, true)) {
                    $finalOrder[] = $id;
                }
            }
            foreach ($existing->keys() as $id) {
                $id = (int) $id;
                if (! in_array($id, $finalOrder, true)) {
                    $finalOrder[] = $id;
                }
            }

            foreach ($finalOrder as $position => $id) {
                ProductImage::query()
                    ->where('product_id', $productId)
                    ->where('id', $id)
                    ->update(['sort_order' => $position + 1]);
            }
        });
    }

    public function replaceImage(int $productId, int $imageId, string $newPath, ?string $altText = null): ProductImageData
    {
        $oldPath = null;

        $image = $this->db->transaction(function () use ($productId, $imageId, $newPath, $altText, &$oldPath): ProductImage {
            Product::query()->lockForUpdate()->findOrFail($productId);

            $target = ProductImage::query()
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->findOrFail($imageId);

            $oldPath = $target->path;
            $target->path = $newPath;
            if ($altText !== null) {
                $target->alt_text = $altText;
            }
            $target->save();

            return $target;
        });

        if (is_string($oldPath) && $oldPath !== '' && $oldPath !== $newPath) {
            $this->deleteMediaIfUnreferenced($oldPath);
        }

        return $this->toImageData($image);
    }

    public function removeImage(int $productId, int $imageId): void
    {
        $oldPath = null;

        $this->db->transaction(function () use ($productId, $imageId, &$oldPath): void {
            Product::query()->lockForUpdate()->findOrFail($productId);

            $target = ProductImage::query()
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->findOrFail($imageId);

            $wasPrimary = $target->is_primary;
            $oldPath = $target->path;
            $target->delete();

            if ($wasPrimary) {
                $replacement = ProductImage::query()
                    ->where('product_id', $productId)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->first();

                if ($replacement !== null) {
                    $replacement->is_primary = true;
                    $replacement->save();
                }
            }
        });

        if (is_string($oldPath) && $oldPath !== '') {
            $this->deleteMediaIfUnreferenced($oldPath);
        }
    }

    /**
     * @return list<RelatedProductLinkData>
     */
    public function listRelatedProductsAdmin(int $productId): array
    {
        $relations = ProductRelation::query()
            ->with(['relatedProduct.images'])
            ->where('product_id', $productId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $result = [];
        foreach ($relations as $relation) {
            $target = $relation->relatedProduct;
            if ($target === null) {
                continue;
            }

            $primaryImage = $target->images->firstWhere('is_primary', true) ?? $target->images->first();

            $result[] = new RelatedProductLinkData(
                id: $relation->id,
                productId: $relation->product_id,
                relatedProductId: $relation->related_product_id,
                relatedProductName: $target->name,
                relatedProductSlug: $target->slug,
                relatedProductStatus: $target->status,
                isSoftDeleted: $target->trashed(),
                primaryImagePath: $primaryImage?->path,
                sortOrder: $relation->sort_order,
            );
        }

        return $result;
    }

    /**
     * @return list<ProductData>
     */
    public function listActiveRelatedProducts(int $productId, int $limit = 12): array
    {
        $products = Product::query()
            ->join('product_relations', 'products.id', '=', 'product_relations.related_product_id')
            ->where('product_relations.product_id', $productId)
            ->where('products.status', ProductStatus::ACTIVE->value)
            ->whereNull('products.deleted_at')
            ->orderBy('product_relations.sort_order')
            ->orderBy('product_relations.id')
            ->select('products.*')
            ->limit(max(1, $limit))
            ->with($this->eagerRelations())
            ->get();

        return $this->mapProducts($products);
    }

    /**
     * @param  list<int>  $excludeRelatedIds
     * @return list<array{id: int, name: string, status: string}>
     */
    public function listRelatedCandidates(int $excludeProductId, array $excludeRelatedIds = []): array
    {
        $exclude = array_values(array_unique(array_merge([$excludeProductId], array_map('intval', $excludeRelatedIds))));

        return Product::query()
            ->whereNotIn('id', $exclude)
            ->where('status', ProductStatus::ACTIVE->value)
            ->orderBy('name')
            ->limit(300)
            ->get(['id', 'name', 'status'])
            ->map(static fn (Product $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'status' => $p->status->value,
            ])
            ->values()
            ->all();
    }

    public function addRelatedProduct(int $productId, int $relatedProductId, ?int $sortOrder = null): void
    {
        if ($productId === $relatedProductId) {
            throw new BusinessException('Không thể gắn sản phẩm làm sản phẩm liên quan của chính nó.', 'product.related_self_forbidden');
        }

        $this->db->transaction(function () use ($productId, $relatedProductId, $sortOrder): void {
            Product::query()->lockForUpdate()->findOrFail($productId);

            $targetExists = Product::query()->where('id', $relatedProductId)->exists();
            if (! $targetExists) {
                throw new BusinessException('Sản phẩm liên quan không tồn tại hoặc đã bị xóa.', 'product.related_not_found');
            }

            $duplicate = ProductRelation::query()
                ->where('product_id', $productId)
                ->where('related_product_id', $relatedProductId)
                ->exists();

            if ($duplicate) {
                throw new BusinessException('Sản phẩm này đã nằm trong danh sách sản phẩm liên quan.', 'product.related_duplicate');
            }

            $nextSort = $sortOrder ?? (((int) ProductRelation::query()->where('product_id', $productId)->max('sort_order')) + 1);

            ProductRelation::query()->create([
                'product_id' => $productId,
                'related_product_id' => $relatedProductId,
                'sort_order' => max(0, $nextSort),
                'created_at' => $this->time->now(),
            ]);
        });
    }

    /**
     * @param  list<int>  $relatedProductIds
     */
    public function addRelatedProducts(int $productId, array $relatedProductIds, ?int $actorAdminId = null, ?string $actorName = null): int
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $relatedProductIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($ids === []) {
            return 0;
        }

        if (in_array($productId, $ids, true)) {
            throw new BusinessException('Không thể gắn sản phẩm làm sản phẩm liên quan của chính nó.', 'product.related_self_forbidden');
        }

        return $this->db->transaction(function () use ($productId, $ids, $actorAdminId, $actorName): int {
            Product::query()->lockForUpdate()->findOrFail($productId);

            $existingTargetIds = Product::query()
                ->whereIn('id', $ids)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $missing = array_values(array_diff($ids, $existingTargetIds));
            if ($missing !== []) {
                throw new BusinessException('Một hoặc nhiều sản phẩm liên quan không tồn tại hoặc đã bị xóa.', 'product.related_not_found');
            }

            $alreadyLinked = ProductRelation::query()
                ->where('product_id', $productId)
                ->whereIn('related_product_id', $ids)
                ->pluck('related_product_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $toInsert = array_values(array_diff($ids, $alreadyLinked));
            if ($toInsert === []) {
                return 0;
            }

            $nextSort = (int) ProductRelation::query()->where('product_id', $productId)->max('sort_order');
            $now = $this->time->now();

            foreach ($toInsert as $relId) {
                $nextSort++;
                ProductRelation::query()->create([
                    'product_id' => $productId,
                    'related_product_id' => $relId,
                    'sort_order' => $nextSort,
                    'created_at' => $now,
                ]);
            }

            $this->audit->record(
                module: 'Product',
                action: 'product.related_added',
                auditableType: 'PRODUCT',
                auditableId: $productId,
                new: ['related_product_ids' => $toInsert, 'added_count' => count($toInsert)],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return count($toInsert);
        });
    }

    public function removeRelatedProduct(int $productId, int $relatedProductId): void
    {
        ProductRelation::query()
            ->where('product_id', $productId)
            ->where('related_product_id', $relatedProductId)
            ->delete();
    }

    /**
     * @param  list<int>  $orderedRelatedProductIds
     */
    public function reorderRelatedProducts(int $productId, array $orderedRelatedProductIds): void
    {
        $this->db->transaction(function () use ($productId, $orderedRelatedProductIds): void {
            Product::query()->lockForUpdate()->findOrFail($productId);

            $existing = ProductRelation::query()
                ->where('product_id', $productId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('related_product_id');

            if ($existing->isEmpty()) {
                return;
            }

            $finalOrder = [];
            foreach ($orderedRelatedProductIds as $relId) {
                $relId = (int) $relId;
                if ($existing->has($relId) && ! in_array($relId, $finalOrder, true)) {
                    $finalOrder[] = $relId;
                }
            }
            foreach ($existing->keys() as $relId) {
                $relId = (int) $relId;
                if (! in_array($relId, $finalOrder, true)) {
                    $finalOrder[] = $relId;
                }
            }

            foreach ($finalOrder as $position => $relId) {
                ProductRelation::query()
                    ->where('product_id', $productId)
                    ->where('related_product_id', $relId)
                    ->update(['sort_order' => $position + 1]);
            }
        });
    }

    /**
     * @param  list<int>  $orderedRelatedProductIds
     */
    public function syncRelatedProducts(int $productId, array $orderedRelatedProductIds): void
    {
        $seen = [];
        $cleanIds = [];
        foreach ($orderedRelatedProductIds as $rawId) {
            $relId = (int) $rawId;
            if ($relId === $productId) {
                throw new BusinessException('Không thể gắn sản phẩm làm sản phẩm liên quan của chính nó.', 'product.related_self_forbidden');
            }
            if (isset($seen[$relId])) {
                throw new BusinessException('Danh sách sản phẩm liên quan không được chứa bản ghi trùng lặp.', 'product.related_duplicate');
            }
            $seen[$relId] = true;
            $cleanIds[] = $relId;
        }

        $this->db->transaction(function () use ($productId, $cleanIds): void {
            Product::query()->lockForUpdate()->findOrFail($productId);

            if ($cleanIds !== []) {
                $validCount = Product::query()->whereIn('id', $cleanIds)->count();
                if ($validCount !== count($cleanIds)) {
                    throw new BusinessException('Một hoặc nhiều sản phẩm liên quan không tồn tại.', 'product.related_not_found');
                }
            }

            ProductRelation::query()->where('product_id', $productId)->delete();

            $now = $this->time->now();
            foreach ($cleanIds as $position => $relId) {
                ProductRelation::query()->create([
                    'product_id' => $productId,
                    'related_product_id' => $relId,
                    'sort_order' => $position + 1,
                    'created_at' => $now,
                ]);
            }
        });
    }

    private function toImageData(ProductImage $image): ProductImageData
    {
        return new ProductImageData(
            id: $image->id,
            productId: $image->product_id,
            productVariantId: $image->product_variant_id,
            path: $image->path,
            altText: $image->alt_text,
            sortOrder: $image->sort_order,
            isPrimary: $image->is_primary,
        );
    }

    private function deleteMediaIfUnreferenced(string $path): void
    {
        if (ProductImage::query()->where('path', $path)->exists()) {
            return;
        }

        $disk = Storage::disk((string) config('filesystems.media_disk', 'public'));
        if ($disk->exists($path)) {
            $disk->delete($path);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createVariant(int $productId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): ProductVariantData
    {
        $variant = $this->db->transaction(function () use ($productId, $attributes, $actorAdminId, $actorName): ProductVariant {
            $product = Product::query()->lockForUpdate()->findOrFail($productId);

            /** @var list<int> $attributeValueIds */
            $attributeValueIds = array_map('intval', $attributes['attribute_value_ids'] ?? []);

            $variant = $this->createVariantRecord(
                product: $product,
                sku: trim((string) $attributes['sku']),
                name: isset($attributes['name']) && trim((string) $attributes['name']) !== '' ? trim((string) $attributes['name']) : null,
                attributeValueIds: $attributeValueIds,
                isDefault: (bool) ($attributes['is_default'] ?? false),
                unitId: isset($attributes['unit_id']) && $attributes['unit_id'] !== '' ? (int) $attributes['unit_id'] : null,
                barcode: isset($attributes['barcode']) && trim((string) $attributes['barcode']) !== '' ? trim((string) $attributes['barcode']) : null,
                weightGrams: isset($attributes['weight_grams']) && $attributes['weight_grams'] !== '' ? (int) $attributes['weight_grams'] : null,
            );

            $this->audit->record(
                module: 'Product',
                action: 'variant.created',
                auditableType: 'PRODUCT_VARIANT',
                auditableId: $variant->id,
                new: ['product_id' => $product->id, 'sku' => $variant->sku],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $variant;
        });

        Event::dispatch(new VariantChanged($productId, $variant->id, 'created'));
        $variant->load(['units.unit', 'units.barcodes', 'attributeValues.attribute', 'attributeValues.attributeValue']);

        return $this->toVariantData($variant);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateVariant(int $productId, int $variantId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): ProductVariantData
    {
        $variant = $this->db->transaction(function () use ($productId, $variantId, $attributes, $actorAdminId, $actorName): ProductVariant {
            $variant = ProductVariant::query()->where('product_id', $productId)->lockForUpdate()->findOrFail($variantId);

            $sku = trim((string) $attributes['sku']);
            if (ProductVariant::withTrashed()->where('sku', $sku)->where('id', '!=', $variant->id)->exists()) {
                throw new BusinessException('Mã SKU biến thể đã tồn tại.', 'variant.duplicate_sku');
            }

            $newStatus = VariantStatus::from((string) ($attributes['status'] ?? $variant->status->value));
            if ($newStatus === VariantStatus::INACTIVE) {
                $otherActiveExists = ProductVariant::query()
                    ->where('product_id', $productId)
                    ->where('id', '!=', $variant->id)
                    ->where('status', VariantStatus::ACTIVE->value)
                    ->exists();
                if (! $otherActiveExists) {
                    throw new BusinessException('Sản phẩm phải có ít nhất một biến thể đang bán.', 'variant.last_active');
                }
            }

            $variant->sku = $sku;
            $variant->name = isset($attributes['name']) && trim((string) $attributes['name']) !== '' ? trim((string) $attributes['name']) : null;
            $variant->status = $newStatus;
            $variant->weight_grams = isset($attributes['weight_grams']) && $attributes['weight_grams'] !== '' ? (int) $attributes['weight_grams'] : null;
            $variant->save();

            $this->audit->record(
                module: 'Product',
                action: 'variant.updated',
                auditableType: 'PRODUCT_VARIANT',
                auditableId: $variant->id,
                new: ['sku' => $variant->sku, 'status' => $variant->status->value],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $variant;
        });

        Event::dispatch(new VariantChanged($productId, $variant->id, 'updated'));
        $variant->load(['units.unit', 'units.barcodes', 'attributeValues.attribute', 'attributeValues.attributeValue']);

        return $this->toVariantData($variant);
    }

    public function deleteVariant(int $productId, int $variantId, ?int $actorAdminId = null, ?string $actorName = null): void
    {
        $this->db->transaction(function () use ($productId, $variantId, $actorAdminId, $actorName): void {
            $variant = ProductVariant::query()->where('product_id', $productId)->lockForUpdate()->findOrFail($variantId);

            $remainingCount = ProductVariant::query()
                ->where('product_id', $productId)
                ->where('id', '!=', $variant->id)
                ->count();

            if ($remainingCount === 0) {
                throw new BusinessException('Không thể xóa biến thể duy nhất của sản phẩm.', 'variant.cannot_delete_last');
            }

            $old = ['sku' => $variant->sku];
            $variant->status = VariantStatus::INACTIVE;
            $variant->save();
            $variant->delete();

            $this->audit->record(
                module: 'Product',
                action: 'variant.deleted',
                auditableType: 'PRODUCT_VARIANT',
                auditableId: $variantId,
                old: $old,
                actor: $this->actor($actorAdminId, $actorName),
            );
        });

        Event::dispatch(new VariantChanged($productId, $variantId, 'deleted'));
    }

    /**
     * @param  array<int, list<int>>  $attributeValueIdsByAttribute
     * @return list<ProductVariantData>
     */
    public function generateVariants(int $productId, array $attributeValueIdsByAttribute, ?int $defaultUnitId = null, ?int $actorAdminId = null, ?string $actorName = null): array
    {
        $filtered = array_filter($attributeValueIdsByAttribute, fn (array $ids): bool => $ids !== []);
        if ($filtered === []) {
            throw new BusinessException('Vui lòng chọn ít nhất một giá trị thuộc tính để tạo biến thể.', 'variant.no_attributes_selected');
        }

        // Enforce category-scoped attributes when the product's category (or its ancestor) has configured them.
        $productCategoryId = (int) Product::query()->whereKey($productId)->value('category_id');
        if ($productCategoryId > 0) {
            $scopedAttributes = $this->attributes->listForCategory($productCategoryId, fallbackToAll: false);
            if ($scopedAttributes !== []) {
                $allowedAttrIds = array_map(static fn ($a): int => $a->id, $scopedAttributes);
                $submittedValueIds = [];
                foreach ($filtered as $attrId => $valIds) {
                    if (! in_array((int) $attrId, $allowedAttrIds, true)) {
                        throw new BusinessException(
                            'Thuộc tính được chọn không áp dụng cho danh mục của sản phẩm này.',
                            'variant.attribute_not_allowed_for_category',
                        );
                    }
                    foreach ($valIds as $vid) {
                        $submittedValueIds[] = (int) $vid;
                    }
                }

                $disallowedValues = AttributeValue::query()
                    ->whereIn('id', array_values(array_unique($submittedValueIds)))
                    ->whereNotIn('attribute_id', $allowedAttrIds)
                    ->exists();

                if ($disallowedValues) {
                    throw new BusinessException(
                        'Giá trị thuộc tính được chọn không thuộc nhóm thuộc tính áp dụng cho danh mục của sản phẩm này.',
                        'variant.attribute_not_allowed_for_category',
                    );
                }
            }
        }

        $combinations = [[]];
        foreach ($filtered as $valueIds) {
            $next = [];
            foreach ($combinations as $combo) {
                foreach ($valueIds as $valueId) {
                    $next[] = [...$combo, (int) $valueId];
                }
            }
            $combinations = $next;
        }

        $created = $this->db->transaction(function () use ($productId, $combinations, $defaultUnitId): array {
            $product = Product::query()->lockForUpdate()->findOrFail($productId);
            if ($product->product_type !== ProductType::VARIABLE) {
                $product->product_type = ProductType::VARIABLE;
                $product->save();
            }

            $createdVariants = [];
            $counter = ProductVariant::withTrashed()->where('product_id', $product->id)->count();

            foreach ($combinations as $combo) {
                [$signature, $label] = $this->buildSignatureAndLabel($combo);
                if (ProductVariant::query()->where('product_id', $product->id)->where('option_signature', $signature)->exists()) {
                    continue;
                }

                $counter++;
                $sku = sprintf('SP-%d-V%02d', $product->id, $counter);
                while (ProductVariant::withTrashed()->where('sku', $sku)->exists()) {
                    $counter++;
                    $sku = sprintf('SP-%d-V%02d', $product->id, $counter);
                }

                $variant = $this->createVariantRecord(
                    product: $product,
                    sku: $sku,
                    name: $label,
                    attributeValueIds: $combo,
                    isDefault: false,
                    unitId: $defaultUnitId,
                    barcode: null,
                    weightGrams: null,
                );

                $createdVariants[] = $variant;
            }

            return $createdVariants;
        });

        return array_map(function (ProductVariant $variant): ProductVariantData {
            $variant->load(['units.unit', 'units.barcodes', 'attributeValues.attribute', 'attributeValues.attributeValue']);

            return $this->toVariantData($variant);
        }, $created);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function addVariantUnit(int $variantId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): VariantUnitData
    {
        $unit = $this->db->transaction(function () use ($variantId, $attributes, $actorAdminId, $actorName): ProductVariantUnit {
            $variant = ProductVariant::query()->findOrFail($variantId);

            if (isset($attributes['product_id']) && $variant->product_id !== (int) $attributes['product_id']) {
                throw new BusinessException('Biến thể không thuộc sản phẩm này.', 'variant_unit.product_mismatch', status: 404);
            }

            $unitId = (int) $attributes['unit_id'];
            if (! Unit::query()->whereKey($unitId)->exists()) {
                throw new BusinessException('Đơn vị tính không tồn tại.', 'variant_unit.unit_not_found');
            }

            if (ProductVariantUnit::query()->where('product_variant_id', $variant->id)->where('unit_id', $unitId)->exists()) {
                throw new BusinessException('Đơn vị tính này đã tồn tại trên biến thể.', 'variant_unit.duplicate');
            }

            $sku = isset($attributes['sku']) && trim((string) $attributes['sku']) !== '' ? trim((string) $attributes['sku']) : null;
            if ($sku !== null && ProductVariantUnit::query()->where('sku', $sku)->exists()) {
                throw new BusinessException('SKU đơn vị đã tồn tại.', 'variant_unit.duplicate_sku');
            }

            $factor = (int) ($attributes['conversion_factor'] ?? 1);
            if ($factor < 1) {
                throw new BusinessException('Hệ số quy đổi phải là số nguyên lớn hơn hoặc bằng 1.', 'variant_unit.invalid_factor');
            }

            $sortOrder = isset($attributes['sort_order']) ? max(0, (int) $attributes['sort_order']) : (int) ProductVariantUnit::query()->where('product_variant_id', $variant->id)->count();

            $variantUnit = ProductVariantUnit::query()->create([
                'product_variant_id' => $variant->id,
                'unit_id' => $unitId,
                'conversion_factor' => $factor,
                'is_basis' => false,
                'sku' => $sku,
                'is_sellable_online' => (bool) ($attributes['is_sellable_online'] ?? true),
                'is_sellable_pos' => (bool) ($attributes['is_sellable_pos'] ?? true),
                'is_purchasable' => (bool) ($attributes['is_purchasable'] ?? true),
                'is_active' => true,
                'sort_order' => $sortOrder,
            ]);

            if (isset($attributes['barcode']) && trim((string) $attributes['barcode']) !== '') {
                $this->insertBarcode($variantUnit->id, trim((string) $attributes['barcode']), true);
            }

            $this->audit->record(
                module: 'Product',
                action: 'variant_unit.created',
                auditableType: 'PRODUCT_VARIANT_UNIT',
                auditableId: $variantUnit->id,
                new: [
                    'product_id' => $variant->product_id,
                    'product_variant_id' => $variant->id,
                    'unit_id' => $unitId,
                    'conversion_factor' => $factor,
                    'sku' => $sku,
                ],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $variantUnit;
        });

        Event::dispatch(new VariantChanged($unit->variant->product_id, $unit->product_variant_id, 'updated'));

        $unit->load(['unit', 'barcodes']);

        return $this->toVariantUnitData($unit);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateVariantUnit(int $productId, int $variantUnitId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): VariantUnitData
    {
        $unit = $this->db->transaction(function () use ($productId, $variantUnitId, $attributes, $actorAdminId, $actorName): ProductVariantUnit {
            /** @var ProductVariantUnit|null $variantUnit */
            $variantUnit = ProductVariantUnit::query()->with('variant')->lockForUpdate()->find($variantUnitId);
            if ($variantUnit === null || $variantUnit->variant->product_id !== $productId) {
                throw new BusinessException('Không tìm thấy đơn vị đóng gói của sản phẩm này.', 'variant_unit.not_found', status: 404);
            }

            $old = [
                'conversion_factor' => $variantUnit->conversion_factor,
                'sku' => $variantUnit->sku,
                'is_sellable_online' => $variantUnit->is_sellable_online,
                'is_sellable_pos' => $variantUnit->is_sellable_pos,
                'is_purchasable' => $variantUnit->is_purchasable,
                'is_active' => $variantUnit->is_active,
                'sort_order' => $variantUnit->sort_order,
            ];

            if (array_key_exists('conversion_factor', $attributes) && $attributes['conversion_factor'] !== null && $attributes['conversion_factor'] !== '') {
                $newFactor = (int) $attributes['conversion_factor'];
                if ($newFactor < 1) {
                    throw new BusinessException('Hệ số quy đổi phải là số nguyên lớn hơn hoặc bằng 1.', 'variant_unit.invalid_factor');
                }

                if ($newFactor !== $variantUnit->conversion_factor) {
                    if ($variantUnit->is_basis) {
                        throw new BusinessException('Đơn vị cơ sở luôn có hệ số quy đổi bằng 1.', 'variant_unit.basis_factor_fixed');
                    }

                    if ($this->variantUnitHasHistory($variantUnit->id)) {
                        throw new BusinessException(
                            'Không thể thay đổi hệ số quy đổi vì đơn vị này đã phát sinh lịch sử kho hoặc bán hàng.',
                            'variant_unit.factor_locked',
                        );
                    }

                    $variantUnit->conversion_factor = $newFactor;
                }
            }

            if (array_key_exists('sku', $attributes)) {
                $sku = $attributes['sku'] !== null && trim((string) $attributes['sku']) !== '' ? trim((string) $attributes['sku']) : null;
                if ($sku !== null && ProductVariantUnit::query()->where('sku', $sku)->whereKeyNot($variantUnit->id)->exists()) {
                    throw new BusinessException('SKU đơn vị đã tồn tại.', 'variant_unit.duplicate_sku');
                }
                $variantUnit->sku = $sku;
            }

            if (array_key_exists('is_sellable_online', $attributes)) {
                $variantUnit->is_sellable_online = (bool) $attributes['is_sellable_online'];
            }

            if (array_key_exists('is_sellable_pos', $attributes)) {
                $variantUnit->is_sellable_pos = (bool) $attributes['is_sellable_pos'];
            }

            if (array_key_exists('is_purchasable', $attributes)) {
                $variantUnit->is_purchasable = (bool) $attributes['is_purchasable'];
            }

            if (array_key_exists('sort_order', $attributes) && $attributes['sort_order'] !== null && $attributes['sort_order'] !== '') {
                $variantUnit->sort_order = max(0, (int) $attributes['sort_order']);
            }

            if (array_key_exists('is_active', $attributes)) {
                $nextActive = (bool) $attributes['is_active'];
                if (! $nextActive && $variantUnit->is_active) {
                    $otherActiveCount = ProductVariantUnit::query()
                        ->where('product_variant_id', $variantUnit->product_variant_id)
                        ->whereKeyNot($variantUnit->id)
                        ->where('is_active', true)
                        ->count();

                    if ($otherActiveCount === 0) {
                        throw new BusinessException('Biến thể phải có ít nhất một đơn vị đang hoạt động.', 'variant_unit.last_active_unit');
                    }
                }
                $variantUnit->is_active = $nextActive;
            }

            $variantUnit->save();

            $this->audit->record(
                module: 'Product',
                action: 'variant_unit.updated',
                auditableType: 'PRODUCT_VARIANT_UNIT',
                auditableId: $variantUnit->id,
                old: $old,
                new: [
                    'conversion_factor' => $variantUnit->conversion_factor,
                    'sku' => $variantUnit->sku,
                    'is_sellable_online' => $variantUnit->is_sellable_online,
                    'is_sellable_pos' => $variantUnit->is_sellable_pos,
                    'is_purchasable' => $variantUnit->is_purchasable,
                    'is_active' => $variantUnit->is_active,
                    'sort_order' => $variantUnit->sort_order,
                ],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $variantUnit;
        });

        Event::dispatch(new VariantChanged($productId, $unit->product_variant_id, 'updated'));

        $unit->load(['unit', 'barcodes']);

        return $this->toVariantUnitData($unit);
    }

    /**
     * @return list<VariantUnitData>
     */
    public function listUnitsByVariant(int $variantId): array
    {
        return ProductVariantUnit::query()
            ->with(['unit', 'barcodes'])
            ->where('product_variant_id', $variantId)
            ->orderByDesc('is_basis')
            ->orderBy('sort_order')
            ->orderBy('conversion_factor')
            ->orderBy('id')
            ->get()
            ->map(fn (ProductVariantUnit $u): VariantUnitData => $this->toVariantUnitData($u))
            ->values()
            ->all();
    }

    public function variantUnitHasHistory(int $variantUnitId): bool
    {
        return $this->lockedUnitIdsFrom([$variantUnitId]) !== [];
    }

    /**
     * @return list<int>
     */
    public function listLockedUnitIdsForProduct(int $productId): array
    {
        $unitIds = ProductVariantUnit::query()
            ->whereHas('variant', fn (Builder $q) => $q->where('product_id', $productId))
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        return $this->lockedUnitIdsFrom($unitIds);
    }

    public function addBarcode(int $variantUnitId, string $barcode, bool $isPrimary = false): void
    {
        $this->db->transaction(function () use ($variantUnitId, $barcode, $isPrimary): void {
            ProductVariantUnit::query()->findOrFail($variantUnitId);
            $this->insertBarcode($variantUnitId, trim($barcode), $isPrimary);
        });
    }

    public function addVariantUnitBarcode(int $productId, int $variantUnitId, string $barcode, bool $isPrimary = false, ?int $actorAdminId = null, ?string $actorName = null): void
    {
        $trimmed = trim($barcode);
        if ($trimmed === '') {
            throw new BusinessException('Vui lòng nhập mã vạch.', 'barcode.empty');
        }

        $this->db->transaction(function () use ($productId, $variantUnitId, $trimmed, $isPrimary, $actorAdminId, $actorName): void {
            /** @var ProductVariantUnit|null $variantUnit */
            $variantUnit = ProductVariantUnit::query()->with('variant')->find($variantUnitId);
            if ($variantUnit === null || $variantUnit->variant->product_id !== $productId) {
                throw new BusinessException('Không tìm thấy đơn vị đóng gói của sản phẩm này.', 'variant_unit.not_found', status: 404);
            }

            $this->insertBarcode($variantUnit->id, $trimmed, $isPrimary);

            $this->audit->record(
                module: 'Product',
                action: 'variant_unit.barcode_added',
                auditableType: 'PRODUCT_VARIANT_UNIT',
                auditableId: $variantUnit->id,
                new: ['barcode' => $trimmed, 'is_primary' => $isPrimary],
                actor: $this->actor($actorAdminId, $actorName),
            );
        });
    }

    /**
     * @param  list<int>  $unitIds
     * @return list<int>
     */
    private function lockedUnitIdsFrom(array $unitIds): array
    {
        if ($unitIds === []) {
            return [];
        }

        /** @var array<int, true> $locked */
        $locked = [];

        $tables = [
            'inventory_transactions' => 'product_variant_unit_id',
            'inventory_batch_balances' => 'product_variant_unit_id',
            'goods_receipt_items' => 'product_variant_unit_id',
            'stock_adjustment_items' => 'product_variant_unit_id',
            'purchase_order_items' => 'product_variant_unit_id',
            'order_items' => 'product_variant_unit_id',
        ];

        foreach ($tables as $table => $column) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $rows = $this->db->table($table)
                ->whereIn($column, $unitIds)
                ->distinct()
                ->pluck($column);

            foreach ($rows as $id) {
                $locked[(int) $id] = true;
            }
        }

        if (Schema::hasTable('stock_conversion_items')) {
            foreach (['source_variant_unit_id', 'target_variant_unit_id'] as $col) {
                $rows = $this->db->table('stock_conversion_items')
                    ->whereIn($col, $unitIds)
                    ->distinct()
                    ->pluck($col);

                foreach ($rows as $id) {
                    $locked[(int) $id] = true;
                }
            }
        }

        $result = array_keys($locked);
        sort($result);

        return $result;
    }

    /**
     * @param  list<int>  $attributeValueIds
     */
    private function createVariantRecord(
        Product $product,
        string $sku,
        ?string $name,
        array $attributeValueIds,
        bool $isDefault,
        ?int $unitId,
        ?string $barcode,
        ?int $weightGrams,
    ): ProductVariant {
        if (ProductVariant::withTrashed()->where('sku', $sku)->exists()) {
            throw new BusinessException("Mã SKU '{$sku}' đã tồn tại.", 'variant.duplicate_sku');
        }

        [$signature, $computedLabel] = $this->buildSignatureAndLabel($attributeValueIds);

        if (ProductVariant::query()->where('product_id', $product->id)->where('option_signature', $signature)->exists()) {
            throw new BusinessException('Tổ hợp thuộc tính biến thể này đã tồn tại.', 'variant.duplicate_combination');
        }

        if ($isDefault) {
            ProductVariant::query()->where('product_id', $product->id)->update(['is_default' => false]);
        }

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => $sku,
            'name' => $name ?? ($computedLabel !== '' ? $computedLabel : null),
            'option_signature' => $signature,
            'is_default' => $isDefault,
            'status' => VariantStatus::ACTIVE,
            'weight_grams' => $weightGrams,
        ]);

        if ($attributeValueIds !== []) {
            $values = AttributeValue::query()->whereIn('id', $attributeValueIds)->get();
            foreach ($values as $val) {
                ProductVariantAttributeValue::query()->create([
                    'product_variant_id' => $variant->id,
                    'attribute_id' => $val->attribute_id,
                    'attribute_value_id' => $val->id,
                ]);
            }
        }

        $resolvedUnitId = $unitId ?? (int) Unit::query()->orderBy('id')->value('id');
        if ($resolvedUnitId === 0) {
            $defaultUnit = Unit::query()->firstOrCreate(
                ['code' => 'CAI'],
                ['name' => 'Cái', 'symbol' => 'cái'],
            );
            $resolvedUnitId = $defaultUnit->id;
        }

        $variantUnit = ProductVariantUnit::query()->create([
            'product_variant_id' => $variant->id,
            'unit_id' => $resolvedUnitId,
            'conversion_factor' => 1,
            'is_basis' => true,
            'is_sellable_online' => true,
            'is_sellable_pos' => true,
            'is_purchasable' => true,
            'is_active' => true,
        ]);

        if ($barcode !== null && $barcode !== '') {
            $this->insertBarcode($variantUnit->id, $barcode, true);
        }

        return $variant;
    }

    private function insertBarcode(int $variantUnitId, string $barcode, bool $isPrimary): void
    {
        if (ProductBarcode::query()->where('barcode', $barcode)->exists()) {
            throw new BusinessException("Mã vạch '{$barcode}' đã tồn tại trên hệ thống.", 'barcode.duplicate');
        }

        if ($isPrimary) {
            ProductBarcode::query()->where('product_variant_unit_id', $variantUnitId)->update(['is_primary' => false]);
        }

        ProductBarcode::query()->create([
            'product_variant_unit_id' => $variantUnitId,
            'barcode' => $barcode,
            'is_primary' => $isPrimary,
        ]);
    }

    /**
     * @param  list<int>  $attributeValueIds
     * @return array{0: string, 1: string}
     */
    private function buildSignatureAndLabel(array $attributeValueIds): array
    {
        if ($attributeValueIds === []) {
            return ['', ''];
        }

        $values = AttributeValue::query()
            ->whereIn('id', $attributeValueIds)
            ->orderBy('attribute_id')
            ->get();

        $pairs = [];
        $labels = [];

        foreach ($values as $val) {
            $pairs[] = $val->attribute_id.':'.$val->id;
            $labels[] = $val->value;
        }

        return [implode('|', $pairs), implode(' / ', $labels)];
    }

    /**
     * @param  Builder<Product>  $query
     * @param  array{q?: string|null, category_id?: int|null, brand_id?: int|null, status?: string|null, featured?: bool|null}  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        if (isset($filters['q']) && trim((string) $filters['q']) !== '') {
            $raw = trim((string) $filters['q']);
            $folded = TextFolder::fold($raw);
            $query->where(function ($q) use ($raw, $folded): void {
                $q->where('search_name', 'like', "%{$folded}%")
                    ->orWhere('name', 'like', "%{$raw}%")
                    ->orWhereHas('variants', function ($vq) use ($raw): void {
                        $vq->where('sku', 'like', "%{$raw}%")
                            ->orWhereHas('units.barcodes', fn ($bq) => $bq->where('barcode', 'like', "%{$raw}%"));
                    });
            });
        }

        if (isset($filters['category_id'])) {
            $categoryIds = $this->categories->selfAndDescendantIds((int) $filters['category_id']);
            $query->whereIn('category_id', $categoryIds !== [] ? $categoryIds : [(int) $filters['category_id']]);
        }

        if (isset($filters['brand_id'])) {
            $query->where('brand_id', (int) $filters['brand_id']);
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['featured']) && $filters['featured'] === true) {
            $query->where('is_featured', true);
        }
    }

    /**
     * @return list<string>
     */
    private function eagerRelations(): array
    {
        return [
            'images',
            'variants.units.unit',
            'variants.units.barcodes',
            'variants.attributeValues.attribute',
            'variants.attributeValues.attributeValue',
        ];
    }

    private function resolveSlug(mixed $rawSlug, string $name, ?int $ignoreId = null): string
    {
        $candidate = Str::slug(is_string($rawSlug) && trim($rawSlug) !== '' ? $rawSlug : $name);
        if ($candidate === '') {
            $candidate = 'san-pham';
        }

        $query = Product::withTrashed()->where('slug', $candidate);
        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw new BusinessException('Đường dẫn (slug) sản phẩm đã tồn tại.', 'product.duplicate_slug');
        }

        return $candidate;
    }

    /**
     * Maps a page of products while remembering category and brand lookups for the duration of the call,
     * so a list of 20 products in 3 categories reads 3 categories, not 20. Nothing is kept between calls.
     *
     * @param  iterable<Product>  $products
     * @return list<ProductData>
     */
    private function mapProducts(iterable $products): array
    {
        $this->lookups = ['category' => [], 'brand' => []];

        try {
            $mapped = [];
            foreach ($products as $product) {
                $mapped[] = $this->toProductData($product);
            }

            return $mapped;
        } finally {
            $this->lookups = null;
        }
    }

    private function toProductData(Product $product): ProductData
    {
        if ($this->lookups !== null) {
            $categoryId = $product->category_id;
            $this->lookups['category'][$categoryId] ??= ['value' => $this->categories->find($categoryId)];
            $category = $this->lookups['category'][$categoryId]['value'];
            $brand = null;
            if ($product->brand_id !== null) {
                $this->lookups['brand'][$product->brand_id] ??= ['value' => $this->brands->find($product->brand_id)];
                $brand = $this->lookups['brand'][$product->brand_id]['value'];
            }
        } else {
            $category = $this->categories->find($product->category_id);
            $brand = $product->brand_id !== null ? $this->brands->find($product->brand_id) : null;
        }

        return new ProductData(
            id: $product->id,
            categoryId: $product->category_id,
            categoryName: $category !== null ? $category->name : '—',
            brandId: $product->brand_id,
            brandName: $brand?->name,
            name: $product->name,
            slug: $product->slug,
            shortDescription: $product->short_description,
            description: $product->description,
            productType: $product->product_type,
            trackExpiry: $product->track_expiry,
            minShelfLifeDays: $product->min_shelf_life_days,
            nearExpiryWarningDays: $product->near_expiry_warning_days,
            isReturnable: $product->is_returnable,
            status: $product->status,
            isFeatured: $product->is_featured,
            metaTitle: $product->meta_title,
            metaDescription: $product->meta_description,
            variants: $product->variants->map(fn (ProductVariant $v): ProductVariantData => $this->toVariantData($v))->values()->all(),
            images: $product->images->map(fn (ProductImage $img): ProductImageData => new ProductImageData(
                id: $img->id,
                productId: $img->product_id,
                productVariantId: $img->product_variant_id,
                path: $img->path,
                altText: $img->alt_text,
                sortOrder: $img->sort_order,
                isPrimary: $img->is_primary,
            ))->values()->all(),
            featuredSortOrder: $product->featured_sort_order,
        );
    }

    private function toVariantData(ProductVariant $variant): ProductVariantData
    {
        $attrs = [];
        foreach ($variant->attributeValues as $av) {
            $attrs[$av->attribute->name] = $av->attributeValue->value;
        }

        return new ProductVariantData(
            id: $variant->id,
            productId: $variant->product_id,
            sku: $variant->sku,
            name: $variant->name,
            optionSignature: $variant->option_signature,
            isDefault: $variant->is_default,
            status: $variant->status,
            weightGrams: $variant->weight_grams,
            units: $variant->units->map(fn (ProductVariantUnit $u): VariantUnitData => $this->toVariantUnitData($u))->values()->all(),
            attributes: $attrs,
        );
    }

    private function toVariantUnitData(ProductVariantUnit $unit): VariantUnitData
    {
        return new VariantUnitData(
            id: $unit->id,
            productVariantId: $unit->product_variant_id,
            unitId: $unit->unit_id,
            unitCode: $unit->unit->code,
            unitName: $unit->unit->name,
            unitSymbol: $unit->unit->symbol,
            conversionFactor: $unit->conversion_factor,
            isBasis: $unit->is_basis,
            sku: $unit->sku,
            isSellableOnline: $unit->is_sellable_online,
            isSellablePos: $unit->is_sellable_pos,
            isPurchasable: $unit->is_purchasable,
            isActive: $unit->is_active,
            barcodes: $unit->barcodes->pluck('barcode')->map(fn ($b): string => (string) $b)->values()->all(),
            sortOrder: $unit->sort_order,
        );
    }

    private function toSellableUnitData(ProductVariantUnit $unit): SellableUnitData
    {
        return new SellableUnitData(
            variantUnitId: $unit->id,
            productId: $unit->variant->product_id,
            productName: $unit->variant->product->name,
            productSlug: $unit->variant->product->slug,
            variantId: $unit->product_variant_id,
            variantName: $unit->variant->name,
            sku: $unit->sku ?? $unit->variant->sku,
            unitId: $unit->unit_id,
            unitName: $unit->unit->name,
            unitSymbol: $unit->unit->symbol,
            conversionFactor: $unit->conversion_factor,
            isBasis: $unit->is_basis,
            isActive: $unit->is_active && $unit->variant->status === VariantStatus::ACTIVE && $unit->variant->product->status === ProductStatus::ACTIVE,
            isSellableOnline: $unit->is_sellable_online,
            isSellablePos: $unit->is_sellable_pos,
        );
    }

    /**
     * @return array{type?: string, id?: int|null, name?: string|null}
     */
    private function actor(?int $adminId, ?string $name): array
    {
        if ($adminId === null) {
            return ['type' => AuditLogger::ACTOR_SYSTEM];
        }

        return [
            'type' => AuditLogger::ACTOR_ADMIN,
            'id' => $adminId,
            'name' => $name,
        ];
    }
}
