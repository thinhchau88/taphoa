<?php

declare(strict_types=1);

namespace App\Modules\Product\Services;

use App\Modules\Brand\Contracts\BrandCatalog;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\DTOs\ProductData;
use App\Modules\Product\DTOs\ProductImageData;
use App\Modules\Product\DTOs\ProductVariantData;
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
use Illuminate\Support\Str;

final class ProductService implements ProductCatalog
{
    /** @var array{category: array<int, array{value: mixed}>, brand: array<int, array{value: mixed}>}|null */
    private ?array $lookups = null;

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly CategoryCatalog $categories,
        private readonly BrandCatalog $brands,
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
            Product::query()->findOrFail($productId);

            if ($isPrimary) {
                ProductImage::query()->where('product_id', $productId)->update(['is_primary' => false]);
            } elseif (! ProductImage::query()->where('product_id', $productId)->exists()) {
                $isPrimary = true;
            }

            return ProductImage::query()->create([
                'product_id' => $productId,
                'product_variant_id' => $variantId,
                'path' => $path,
                'alt_text' => $altText,
                'is_primary' => $isPrimary,
            ]);
        });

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

    public function removeImage(int $productId, int $imageId): void
    {
        ProductImage::query()->where('product_id', $productId)->findOrFail($imageId)->delete();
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
    public function addVariantUnit(int $variantId, array $attributes): VariantUnitData
    {
        $unit = $this->db->transaction(function () use ($variantId, $attributes): ProductVariantUnit {
            $variant = ProductVariant::query()->findOrFail($variantId);
            $unitId = (int) $attributes['unit_id'];

            if (ProductVariantUnit::query()->where('product_variant_id', $variant->id)->where('unit_id', $unitId)->exists()) {
                throw new BusinessException('Đơn vị tính này đã tồn tại trên biến thể.', 'variant_unit.duplicate');
            }

            $sku = isset($attributes['sku']) && trim((string) $attributes['sku']) !== '' ? trim((string) $attributes['sku']) : null;
            if ($sku !== null && ProductVariantUnit::query()->where('sku', $sku)->exists()) {
                throw new BusinessException('SKU đơn vị đã tồn tại.', 'variant_unit.duplicate_sku');
            }

            $factor = max(1, (int) ($attributes['conversion_factor'] ?? 1));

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
            ]);

            if (isset($attributes['barcode']) && trim((string) $attributes['barcode']) !== '') {
                $this->insertBarcode($variantUnit->id, trim((string) $attributes['barcode']), true);
            }

            return $variantUnit;
        });

        $unit->load(['unit', 'barcodes']);

        return $this->toVariantUnitData($unit);
    }

    public function addBarcode(int $variantUnitId, string $barcode, bool $isPrimary = false): void
    {
        $this->db->transaction(function () use ($variantUnitId, $barcode, $isPrimary): void {
            ProductVariantUnit::query()->findOrFail($variantUnitId);
            $this->insertBarcode($variantUnitId, trim($barcode), $isPrimary);
        });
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
