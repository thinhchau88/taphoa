<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Pricing\Contracts\PriceResolver;
use App\Modules\Pricing\DTOs\PriceQuery;
use App\Modules\Pricing\DTOs\ResolvedPrice;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\DTOs\ProductData;
use App\Modules\Product\Enums\ProductStatus;
use App\Modules\Product\Enums\VariantStatus;
use App\Modules\Sales\Contracts\StorefrontCatalogQuery;
use App\Modules\Sales\DTOs\StorefrontProductCardData;
use App\Modules\Sales\DTOs\StorefrontProductDetailData;

final class StorefrontCatalogService implements StorefrontCatalogQuery
{
    public function __construct(
        private readonly ProductCatalog $products,
        private readonly PriceResolver $pricing,
        private readonly CustomerDirectory $customers,
        private readonly StockQuery $stockQuery,
    ) {}

    /**
     * @param  array{q?: string|null, category_id?: int|null, brand_id?: int|null, featured?: bool|null}  $filters
     * @return list<StorefrontProductCardData>
     */
    public function listProducts(array $filters = [], ?int $customerId = null, ?int $limit = null): array
    {
        return $this->cards($this->products->listStorefront($filters, $limit), $customerId);
    }

    /**
     * @param  list<ProductData>  $items
     * @return list<StorefrontProductCardData>
     */
    private function cards(array $items, ?int $customerId): array
    {
        $customer = $customerId !== null ? $this->customers->find($customerId) : null;
        $groupId = $customer->customerGroupId ?? $this->customers->registrationDefaultGroup()->id;
        $priceListId = $customer?->priceListId;

        $defaultUnitIds = [];
        foreach ($items as $product) {
            $defaultUnit = $product->defaultVariant()?->basisUnit();
            if ($defaultUnit !== null) {
                $defaultUnitIds[] = $defaultUnit->id;
            }
        }
        $sellableByUnit = $this->stockQuery->sellableAvailabilityMany($defaultUnitIds);

        return array_map(function (ProductData $product) use ($customer, $groupId, $priceListId, $sellableByUnit): StorefrontProductCardData {
            $defaultVariant = $product->defaultVariant();
            $defaultUnit = $defaultVariant?->basisUnit();

            $price = $defaultUnit !== null
                ? $this->pricing->resolve(new PriceQuery(
                    variantUnitId: $defaultUnit->id,
                    quantity: 1,
                    customerId: $customer?->id,
                    customerGroupId: $groupId,
                    customerPriceListId: $priceListId,
                ))
                : ResolvedPrice::missing('Sản phẩm chưa có đơn vị bán.');

            $isInStock = $product->status === ProductStatus::ACTIVE
                && $defaultVariant !== null
                && $defaultVariant->status === VariantStatus::ACTIVE
                && $defaultUnit !== null
                && $defaultUnit->isActive
                && $defaultUnit->isSellableOnline
                && (($sellableByUnit[$defaultUnit->id] ?? 0) > 0);

            return new StorefrontProductCardData(
                product: $product,
                defaultVariantUnitId: $defaultUnit?->id,
                price: $price,
                isInStock: $isInStock,
            );
        }, $items);
    }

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
    public function filterCatalog(array $filters = [], ?int $customerId = null, int $page = 1, int $perPage = 12): array
    {
        $sortKey = $filters['sort'] ?? 'newest';
        $needsPrices = ($filters['price_min'] ?? null) !== null
            || ($filters['price_max'] ?? null) !== null
            || ($filters['attribute_value_ids'] ?? []) !== []
            || ! in_array($sortKey, ['newest', 'featured'], true);

        if (! $needsPrices) {
            // Fast path: page and order in SQL, then price only the cards on this page.
            $page = $this->products->pageStorefront([
                'q' => $filters['q'] ?? null,
                'category_id' => $filters['category_id'] ?? null,
                'brand_id' => $filters['brand_id'] ?? null,
                'featured' => $filters['featured'] ?? null,
            ], $sortKey, $page, $perPage);

            return [
                'items' => $this->cards($page['items'], $customerId),
                'total' => $page['total'],
                'page' => $page['page'],
                'per_page' => $page['per_page'],
                'last_page' => $page['last_page'],
            ];
        }

        // Price filters and price sorting need every product's price, so they price the whole catalogue.
        $cards = $this->listProducts([
            'q' => $filters['q'] ?? null,
            'category_id' => $filters['category_id'] ?? null,
            'brand_id' => $filters['brand_id'] ?? null,
            'featured' => $filters['featured'] ?? null,
        ], $customerId);

        $priceMin = $filters['price_min'] ?? null;
        $priceMax = $filters['price_max'] ?? null;
        $attrValueIds = $filters['attribute_value_ids'] ?? [];

        $filtered = array_values(array_filter($cards, function (StorefrontProductCardData $card) use ($priceMin, $priceMax, $attrValueIds): bool {
            $amount = $card->price->found && $card->price->unitPrice !== null
                ? $card->price->unitPrice->amount()
                : null;

            if ($priceMin !== null && ($amount === null || $amount < $priceMin)) {
                return false;
            }
            if ($priceMax !== null && ($amount === null || $amount > $priceMax)) {
                return false;
            }

            if ($attrValueIds !== []) {
                $productAttrValues = [];
                foreach ($card->product->variants as $variant) {
                    foreach ($variant->attributes as $valId => $label) {
                        $productAttrValues[] = (int) $valId;
                    }
                }
                if (array_intersect($attrValueIds, $productAttrValues) === []) {
                    return false;
                }
            }

            return true;
        }));

        $sort = $filters['sort'] ?? 'newest';
        usort($filtered, function (StorefrontProductCardData $a, StorefrontProductCardData $b) use ($sort): int {
            $pa = $a->price->unitPrice?->amount() ?? PHP_INT_MAX;
            $pb = $b->price->unitPrice?->amount() ?? PHP_INT_MAX;

            return match ($sort) {
                'price_asc' => $pa <=> $pb,
                'price_desc' => ($b->price->unitPrice?->amount() ?? -1) <=> ($a->price->unitPrice?->amount() ?? -1),
                'featured' => ($b->product->isFeatured ? 1 : 0) <=> ($a->product->isFeatured ? 1 : 0),
                default => $b->product->id <=> $a->product->id,
            };
        });

        $total = count($filtered);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = max(1, min($page, $lastPage));
        $offset = ($currentPage - 1) * $perPage;

        return [
            'items' => array_slice($filtered, $offset, $perPage),
            'total' => $total,
            'page' => $currentPage,
            'per_page' => $perPage,
            'last_page' => $lastPage,
        ];
    }

    public function findProductBySlug(string $slug, ?int $customerId = null): ?StorefrontProductDetailData
    {
        $product = $this->products->findActiveBySlug($slug);
        if ($product === null) {
            return null;
        }

        $customer = $customerId !== null ? $this->customers->find($customerId) : null;
        $groupId = $customer->customerGroupId ?? $this->customers->registrationDefaultGroup()->id;
        $priceListId = $customer?->priceListId;

        $unitPrices = [];
        foreach ($product->variants as $variant) {
            foreach ($variant->units as $unit) {
                if (! $unit->isActive) {
                    continue;
                }

                $unitPrices[$unit->id] = $this->pricing->resolve(new PriceQuery(
                    variantUnitId: $unit->id,
                    quantity: 1,
                    customerId: $customer?->id,
                    customerGroupId: $groupId,
                    customerPriceListId: $priceListId,
                ));
            }
        }

        return new StorefrontProductDetailData(
            product: $product,
            unitPrices: $unitPrices,
        );
    }

    /**
     * @return list<StorefrontProductCardData>
     */
    public function relatedProducts(int $productId, int $categoryId, ?int $customerId = null, int $limit = 4): array
    {
        // One extra row, because the product itself may be in the category's first rows; only the
        // cards that are actually shown get priced.
        $products = $this->products->listStorefront(['category_id' => $categoryId], $limit + 1);

        $related = array_values(array_filter(
            $products,
            fn (ProductData $p): bool => $p->id !== $productId,
        ));

        return $this->cards(array_slice($related, 0, $limit), $customerId);
    }
}
