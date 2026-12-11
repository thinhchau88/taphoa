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
        $items = [];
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

                    $items[] = new PosProductItemData(
                        productId: $barcodeUnit->productId,
                        variantId: $barcodeUnit->variantId,
                        variantUnitId: $barcodeUnit->variantUnitId,
                        productName: $barcodeUnit->productName,
                        variantName: $barcodeUnit->variantName,
                        sku: $barcodeUnit->sku,
                        unitName: $barcodeUnit->unitName,
                        categoryId: $product->categoryId,
                        categoryName: $product->categoryName,
                        imageUrl: $product->primaryImagePath() ? asset('storage/'.$product->primaryImagePath()) : null,
                        availableQuantity: $availability->availableQuantity,
                        unitPrice: $resolved->unitPrice?->toDecimal(),
                        hasPrice: $resolved->found,
                    );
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

                    $items[] = new PosProductItemData(
                        productId: $product->id,
                        variantId: $variant->id,
                        variantUnitId: $unit->id,
                        productName: $product->name,
                        variantName: $variant->name,
                        sku: $variant->sku,
                        unitName: $unit->unitName,
                        categoryId: $product->categoryId,
                        categoryName: $product->categoryName,
                        imageUrl: $product->primaryImagePath() ? asset('storage/'.$product->primaryImagePath()) : null,
                        availableQuantity: $availability->availableQuantity,
                        unitPrice: $resolved->unitPrice?->toDecimal(),
                        hasPrice: $resolved->found,
                    );

                    $seenUnitIds[$unit->id] = true;
                    if (count($items) >= $limit) {
                        return $items;
                    }
                }
            }
        }

        return $items;
    }
}
