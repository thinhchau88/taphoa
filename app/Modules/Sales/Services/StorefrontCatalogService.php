<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Pricing\Contracts\PriceResolver;
use App\Modules\Pricing\DTOs\PriceQuery;
use App\Modules\Pricing\DTOs\ResolvedPrice;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\DTOs\ProductData;
use App\Modules\Sales\Contracts\StorefrontCatalogQuery;
use App\Modules\Sales\DTOs\StorefrontProductCardData;
use App\Modules\Sales\DTOs\StorefrontProductDetailData;

final class StorefrontCatalogService implements StorefrontCatalogQuery
{
    public function __construct(
        private readonly ProductCatalog $products,
        private readonly PriceResolver $pricing,
        private readonly CustomerDirectory $customers,
    ) {}

    /**
     * @param  array{q?: string|null, category_id?: int|null, brand_id?: int|null, featured?: bool|null}  $filters
     * @return list<StorefrontProductCardData>
     */
    public function listProducts(array $filters = [], ?int $customerId = null): array
    {
        $items = $this->products->listStorefront($filters);
        $customer = $customerId !== null ? $this->customers->find($customerId) : null;
        $groupId = $customer->customerGroupId ?? $this->customers->registrationDefaultGroup()->id;
        $priceListId = $customer?->priceListId;

        return array_map(function (ProductData $product) use ($customer, $groupId, $priceListId): StorefrontProductCardData {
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

            return new StorefrontProductCardData(
                product: $product,
                defaultVariantUnitId: $defaultUnit?->id,
                price: $price,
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
        $cards = $this->listProducts(['category_id' => $categoryId], $customerId);

        $related = array_values(array_filter(
            $cards,
            fn (StorefrontProductCardData $c): bool => $c->product->id !== $productId,
        ));

        return array_slice($related, 0, $limit);
    }
}
