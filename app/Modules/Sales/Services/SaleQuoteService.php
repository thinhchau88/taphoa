<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Customer\Enums\CustomerStatus;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Inventory\DTOs\AlternativeUnitAvailabilityData;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Contracts\PriceResolver;
use App\Modules\Pricing\DTOs\PriceQuery;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Promotion\Contracts\ProductDiscountResolver;
use App\Modules\Sales\DTOs\PlaceSaleRequest;
use App\Modules\Sales\DTOs\SaleQuoteData;
use App\Modules\Sales\DTOs\SaleQuoteLineData;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;

final class SaleQuoteService
{
    public function __construct(
        private readonly CustomerDirectory $customers,
        private readonly ProductCatalog $products,
        private readonly PriceResolver $pricing,
        private readonly PriceListDirectory $priceLists,
        private readonly StockQuery $stockQuery,
        private readonly ProductDiscountResolver $productDiscounts,
        private readonly BusinessTime $time,
    ) {}

    public function quote(PlaceSaleRequest $request): SaleQuoteData
    {
        if ($request->lines === []) {
            throw new BusinessException('Đơn hàng phải có ít nhất một sản phẩm.', 'sales.empty_lines');
        }

        $customer = $this->customers->find($request->customerId);
        if ($customer === null) {
            throw new BusinessException('Không tìm thấy khách hàng.', 'sales.customer_not_found');
        }
        if ($customer->status !== CustomerStatus::ACTIVE) {
            throw new BusinessException('Tài khoản khách hàng đang bị khóa hoặc ngừng hoạt động.', 'sales.customer_inactive');
        }
        if ($request->channel === OrderChannel::ONLINE && $customer->isWalkIn) {
            throw new BusinessException('Đơn hàng trực tuyến không thể sử dụng khách lẻ tại quầy.', 'sales.walk_in_online_forbidden');
        }

        $effectivePriceListId = $customer->priceListId ?? $customer->defaultPriceListId;
        $priceList = $this->priceLists->find($effectivePriceListId);
        if ($priceList === null) {
            throw new BusinessException('Không tìm thấy bảng giá mặc định của khách hàng.', 'sales.price_list_not_found');
        }

        $now = $this->time->now();
        $resolvedEntries = [];
        $discountTargets = [];

        foreach ($request->lines as $index => $line) {
            if ($line->quantity <= 0) {
                throw new BusinessException('Số lượng sản phẩm phải lớn hơn 0.', 'sales.invalid_quantity');
            }

            $unit = $this->products->findSellableUnit($line->variantUnitId);
            if ($unit === null || ! $unit->isActive) {
                throw new BusinessException("Đơn vị sản phẩm #{$line->variantUnitId} không tồn tại hoặc đã ngừng bán.", 'sales.unit_unavailable');
            }

            if ($request->channel === OrderChannel::ONLINE && ! $unit->isSellableOnline) {
                throw new BusinessException("{$unit->productName} ({$unit->unitName}) không mở bán trực tuyến.", 'sales.unit_not_sellable_online');
            }
            if ($request->channel === OrderChannel::POS && ! $unit->isSellablePos) {
                throw new BusinessException("{$unit->productName} ({$unit->unitName}) không mở bán tại quầy.", 'sales.unit_not_sellable_pos');
            }

            $resolved = $this->pricing->resolveOrFail(new PriceQuery(
                variantUnitId: $unit->variantUnitId,
                quantity: $line->quantity,
                customerId: $customer->id,
                customerGroupId: $customer->customerGroupId,
                customerPriceListId: $customer->priceListId,
                at: $now,
            ));

            $unitPrice = $resolved->unitPrice ?? Money::zero();

            // Online checkout validates exact sellable availability up-front; POS retains aggregate pre-check
            // and relies on StockAllocationService::issueImmediate() under lock to enforce FEFO/batch eligibility
            // and raise inventory.insufficient_stock when only expired/blocked batches remain.
            $sellableQuantity = $request->channel === OrderChannel::ONLINE
                ? $this->stockQuery->sellableAvailability($unit->variantUnitId)
                : $this->stockQuery->availability($unit->variantUnitId)->availableQuantity;

            if ($sellableQuantity < $line->quantity) {
                $alternatives = $this->stockQuery->alternativeUnitsAvailability($unit->variantUnitId);
                $altParts = array_map(
                    static fn (AlternativeUnitAvailabilityData $alt): string => "{$alt->sellableQuantity} {$alt->unitName}",
                    $alternatives,
                );
                $altContext = array_map(
                    static fn (AlternativeUnitAvailabilityData $alt): array => [
                        'variant_unit_id' => $alt->variantUnitId,
                        'unit_name' => $alt->unitName,
                        'conversion_factor' => $alt->conversionFactor,
                        'sellable_quantity' => $alt->sellableQuantity,
                    ],
                    $alternatives,
                );

                $message = "Sản phẩm {$unit->productName} ({$unit->unitName}) chỉ còn {$sellableQuantity} có thể bán, không đủ {$line->quantity}.";
                if ($altParts !== []) {
                    $message .= ' Cùng sản phẩm ở đơn vị khác: '.implode(', ', $altParts).'.';
                }

                throw new BusinessException(
                    message: $message,
                    errorCode: 'sales.insufficient_stock',
                    context: [
                        'product_id' => $unit->productId,
                        'variant_id' => $unit->variantId,
                        'variant_unit_id' => $unit->variantUnitId,
                        'product_name' => $unit->productName,
                        'variant_name' => $unit->variantName,
                        'unit_name' => $unit->unitName,
                        'conversion_factor' => $unit->conversionFactor,
                        'needed_quantity' => $line->quantity,
                        'available_quantity' => $sellableQuantity,
                        'alternative_units' => $altContext,
                    ],
                );
            }

            $resolvedEntries[$index] = [
                'line' => $line,
                'unit' => $unit,
                'priceListId' => $resolved->priceListId,
                'unitPrice' => $unitPrice,
                'sellableQuantity' => $sellableQuantity,
            ];
            $discountTargets[] = [
                'product_id' => $unit->productId,
                'variant_unit_id' => $unit->variantUnitId,
                'unit_price' => $unitPrice,
            ];
        }

        $productDiscountsByUnit = $this->productDiscounts->resolveMany($discountTargets, $now);

        $lineDrafts = [];
        $itemsSubtotal = Money::zero();
        $itemsDiscountTotal = Money::zero();
        $netWeights = [];

        foreach ($resolvedEntries as $index => $entry) {
            $line = $entry['line'];
            $unit = $entry['unit'];
            /** @var Money $unitPrice */
            $unitPrice = $entry['unitPrice'];

            $gross = $unitPrice->multiply($line->quantity);
            $resolvedProductDiscount = $productDiscountsByUnit[$unit->variantUnitId] ?? null;
            $productLineDiscount = $resolvedProductDiscount !== null
                ? $resolvedProductDiscount->discountPerUnit->multiply($line->quantity)
                : Money::zero();
            if ($productLineDiscount->greaterThan($gross)) {
                $productLineDiscount = $gross;
            }

            $manualDiscount = Money::fromDecimal($line->manualDiscountAmount);
            if ($manualDiscount->isNegative()) {
                throw new BusinessException('Giảm giá dòng sản phẩm không hợp lệ.', 'sales.invalid_line_discount');
            }

            $totalLineDiscount = $productLineDiscount->add($manualDiscount);
            if ($totalLineDiscount->greaterThan($gross)) {
                throw new BusinessException('Giảm giá dòng sản phẩm không hợp lệ.', 'sales.invalid_line_discount');
            }

            $lineAfterDiscount = $gross->subtract($totalLineDiscount);

            $itemsSubtotal = $itemsSubtotal->add($gross);
            $itemsDiscountTotal = $itemsDiscountTotal->add($totalLineDiscount);
            $netWeights[$index] = max(0, $lineAfterDiscount->amount());

            $lineDrafts[$index] = [
                'unit' => $unit,
                'quantity' => $line->quantity,
                'priceListId' => $entry['priceListId'],
                'unitPrice' => $unitPrice,
                'discount' => $totalLineDiscount,
                'lineAfterDiscount' => $lineAfterDiscount,
                'availableQuantity' => $entry['sellableQuantity'],
            ];
        }

        $orderDiscount = Money::fromDecimal($request->orderDiscountAmount);
        $subtotalAfterItemDiscounts = $itemsSubtotal->subtract($itemsDiscountTotal);
        if ($orderDiscount->isNegative() || $orderDiscount->greaterThan($subtotalAfterItemDiscounts)) {
            throw new BusinessException('Giảm giá toàn đơn không hợp lệ.', 'sales.invalid_order_discount');
        }

        $shippingFee = Money::fromDecimal($request->shippingFee);
        if ($shippingFee->isNegative()) {
            throw new BusinessException('Phí vận chuyển không hợp lệ.', 'sales.invalid_shipping_fee');
        }

        $allocatedDiscounts = [];
        if ($orderDiscount->amount() > 0 && array_sum($netWeights) > 0) {
            $allocatedDiscounts = $orderDiscount->allocate($netWeights);
        }

        $quoteLines = [];
        foreach ($lineDrafts as $index => $draft) {
            $unit = $draft['unit'];
            $orderDiscPart = $allocatedDiscounts[$index] ?? Money::zero();
            $netAmount = $draft['lineAfterDiscount']->subtract($orderDiscPart);

            $quoteLines[] = new SaleQuoteLineData(
                productId: $unit->productId,
                productVariantId: $unit->variantId,
                productVariantUnitId: $unit->variantUnitId,
                sku: $unit->sku,
                barcode: null,
                productName: $unit->productName,
                variantName: $unit->variantName ?? $unit->productName,
                variantAttributes: null,
                unitName: $unit->unitName,
                conversionFactor: $unit->conversionFactor,
                priceListId: $draft['priceListId'],
                quantity: $draft['quantity'],
                unitPrice: $draft['unitPrice']->toDecimal(),
                discountAmount: $draft['discount']->toDecimal(),
                orderDiscountAllocated: $orderDiscPart->toDecimal(),
                lineTotal: $draft['lineAfterDiscount']->toDecimal(),
                netAmount: $netAmount->toDecimal(),
                availableQuantity: $draft['availableQuantity'],
            );
        }

        $grandTotal = $subtotalAfterItemDiscounts->subtract($orderDiscount)->add($shippingFee);

        return new SaleQuoteData(
            customer: $customer,
            priceListId: $priceList->id,
            priceListCode: $priceList->code,
            priceListName: $priceList->name,
            itemsSubtotal: $itemsSubtotal->toDecimal(),
            itemsDiscountTotal: $itemsDiscountTotal->toDecimal(),
            orderDiscountAmount: $orderDiscount->toDecimal(),
            shippingFee: $shippingFee->toDecimal(),
            grandTotal: $grandTotal->toDecimal(),
            lines: $quoteLines,
        );
    }
}
