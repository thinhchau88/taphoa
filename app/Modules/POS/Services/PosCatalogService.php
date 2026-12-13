<?php

declare(strict_types=1);

namespace App\Modules\POS\Services;

use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\POS\DTOs\PosProductItemData;
use App\Modules\Pricing\Contracts\PriceResolver;
use App\Modules\Pricing\DTOs\PriceQuery;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\Enums\VariantStatus;
use App\Shared\Support\BusinessTime;

final class PosCatalogService
{
    public function __construct(
        private readonly ProductCatalog $products,
        private readonly CustomerDirectory $customers,
        private readonly PriceResolver $pricing,
        private readonly StockQuery $stockQuery,
        private readonly BusinessTime $time,
    ) {}

    /**
     * @return list<PosProductItemData>
     */
    public function search(?string $q = null, ?int $categoryId = null, ?int $customerId = null, int $limit = 40): array
    {
        $customer = $customerId !== null ? $this->customers->find($customerId) : null;
        if ($customer === null) {
            $customer = $this->customers->walkIn();
        }

        $now = $this->time->now();
        $trimmed = $q !== null ? trim($q) : '';
        /** @var list<array{
         *     productId: int,
         *     variantId: int,
         *     variantUnitId: int,
         *     productName: string,
         *     variantName: ?string,
         *     sku: string,
         *     unitName: string,
         *     categoryId: int,
         *     categoryName: string,
         *     imageUrl: ?string,
         *     availableQuantity: int,
         *     unitPrice: ?string,
         *     hasPrice: bool,
         *     conversionFactor: int
         * }> $drafts */
        $drafts = [];
        $seenUnitIds = [];

        // Exact barcode lookup first for fast scanner workflows.
        if ($trimmed !== '') {
            $barcodeUnit = $this->products->findByBarcode($trimmed);
            if ($barcodeUnit !== null && $barcodeUnit->isActive && $barcodeUnit->isSellablePos) {
                $product = $this->products->find($barcodeUnit->productId);
                if ($product !== null && ($categoryId === null || $product->categoryId === $categoryId)) {
                    $resolved = $this->pricing->resolve(new PriceQuery(
                        variantUnitId: $barcodeUnit->variantUnitId,
                        quantity: 1,
                        customerId: $customer->id,
                        customerGroupId: $customer->customerGroupId,
                        customerPriceListId: $customer->priceListId,
                        at: $now,
                    ));
                    $availability = $this->stockQuery->availability($barcodeUnit->variantUnitId);

                    $drafts[] = [
                        'productId' => $barcodeUnit->productId,
                        'variantId' => $barcodeUnit->variantId,
                        'variantUnitId' => $barcodeUnit->variantUnitId,
                        'productName' => $barcodeUnit->productName,
                        'variantName' => $barcodeUnit->variantName,
                        'sku' => $barcodeUnit->sku,
                        'unitName' => $barcodeUnit->unitName,
                        'categoryId' => $product->categoryId,
                        'categoryName' => $product->categoryName,
                        'imageUrl' => $product->primaryImagePath() ? asset('storage/'.$product->primaryImagePath()) : null,
                        'availableQuantity' => $availability->availableQuantity,
                        'unitPrice' => $resolved->unitPrice?->toDecimal(),
                        'hasPrice' => $resolved->found,
                        'conversionFactor' => $barcodeUnit->conversionFactor,
                    ];
                    $seenUnitIds[$barcodeUnit->variantUnitId] = true;
                }
            }
        }

        // Read only as many products as can fill the result (a product may contribute several units).
        $products = $this->products->listStorefront([
            'q' => $trimmed !== '' ? $trimmed : null,
            'category_id' => $categoryId,
        ], $limit * 2);

        foreach ($products as $product) {
            foreach ($product->variants as $variant) {
                if ($variant->status !== VariantStatus::ACTIVE) {
                    continue;
                }
                foreach ($variant->units as $unit) {
                    if (! $unit->isActive || ! $unit->isSellablePos || isset($seenUnitIds[$unit->id])) {
                        continue;
                    }

                    $resolved = $this->pricing->resolve(new PriceQuery(
                        variantUnitId: $unit->id,
                        quantity: 1,
                        customerId: $customer->id,
                        customerGroupId: $customer->customerGroupId,
                        customerPriceListId: $customer->priceListId,
                        at: $now,
                    ));
                    $availability = $this->stockQuery->availability($unit->id);

                    $drafts[] = [
                        'productId' => $product->id,
                        'variantId' => $variant->id,
                        'variantUnitId' => $unit->id,
                        'productName' => $product->name,
                        'variantName' => $variant->name,
                        'sku' => $variant->sku,
                        'unitName' => $unit->unitName,
                        'categoryId' => $product->categoryId,
                        'categoryName' => $product->categoryName,
                        'imageUrl' => $product->primaryImagePath() ? asset('storage/'.$product->primaryImagePath()) : null,
                        'availableQuantity' => $availability->availableQuantity,
                        'unitPrice' => $resolved->unitPrice?->toDecimal(),
                        'hasPrice' => $resolved->found,
                        'conversionFactor' => $unit->conversionFactor,
                    ];

                    $seenUnitIds[$unit->id] = true;
                    if (count($drafts) >= $limit) {
                        break 3;
                    }
                }
            }
        }

        if ($drafts === []) {
            return [];
        }

        // Single batched query to flag out-of-stock units whose variant holds sellable stock in another unit.
        $variantIds = array_values(array_unique(array_map(static fn (array $d): int => $d['variantId'], $drafts)));
        $sellableByVariant = $this->stockQuery->sellableUnitsByVariants($variantIds);

        $items = [];
        foreach ($drafts as $d) {
            $hasConvertible = false;
            foreach ($sellableByVariant[$d['variantId']] ?? [] as $alt) {
                if ($alt->variantUnitId !== $d['variantUnitId'] && $alt->sellableQuantity > 0) {
                    $hasConvertible = true;
                    break;
                }
            }

            $items[] = new PosProductItemData(
                productId: $d['productId'],
                variantId: $d['variantId'],
                variantUnitId: $d['variantUnitId'],
                productName: $d['productName'],
                variantName: $d['variantName'],
                sku: $d['sku'],
                unitName: $d['unitName'],
                categoryId: $d['categoryId'],
                categoryName: $d['categoryName'],
                imageUrl: $d['imageUrl'],
                availableQuantity: $d['availableQuantity'],
                unitPrice: $d['unitPrice'],
                hasPrice: $d['hasPrice'],
                conversionFactor: $d['conversionFactor'],
                hasConvertibleStock: $hasConvertible,
            );
        }

        return $items;
    }
}
