<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Inventory\Contracts\StockAllocator;
use App\Modules\Order\Contracts\OrderDirectory;
use App\Modules\Order\Contracts\OrderPort;
use App\Modules\Order\DTOs\CreateOrderInput;
use App\Modules\Order\DTOs\CreateOrderItemInput;
use App\Modules\Order\DTOs\OrderData;
use App\Modules\Order\Enums\FulfilmentType;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Order\Enums\OrderDebtStatus;
use App\Modules\Order\Enums\OrderInventoryStatus;
use App\Modules\Order\Enums\OrderPaymentStatus;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\Sales\DTOs\PlaceSaleRequest;
use App\Modules\Sales\Services\SaleQuoteService;
use App\Modules\Sales\Support\IdempotencyKeys;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;

final class PlaceOnlineOrderAction
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly BusinessTime $time,
        private readonly SaleQuoteService $quoteService,
        private readonly OrderDirectory $orderDirectory,
        private readonly OrderPort $orderPort,
        private readonly StockAllocator $stockAllocator,
        private readonly PaymentProcessor $payments,
    ) {}

    public function execute(PlaceSaleRequest $request): OrderData
    {
        if ($request->idempotencyKey !== null) {
            $existing = $this->orderDirectory->findByIdempotencyKey($request->idempotencyKey);
            if ($existing !== null) {
                return $existing;
            }
        }

        if ($request->fulfilmentType === FulfilmentType::DELIVERY && trim((string) $request->deliveryAddress) === '') {
            throw new BusinessException('Đơn giao hàng trực tuyến phải có địa chỉ nhận hàng.', 'sales.delivery_address_required');
        }

        $methodCode = strtoupper($request->paymentMethodCode);
        if (! in_array($methodCode, ['COD', 'BANK_TRANSFER', 'MOMO', 'ZALOPAY', 'CREDIT'], true)) {
            throw new BusinessException("Phương thức thanh toán [{$methodCode}] không hỗ trợ cho đơn trực tuyến.", 'sales.unsupported_online_method');
        }

        $quote = $this->quoteService->quote($request);

        if ($methodCode === 'CREDIT' && ! $quote->customer->creditEnabled) {
            throw new BusinessException('Tài khoản của bạn chưa được bật mua hàng ghi nợ.', 'sales.credit_not_enabled');
        }

        $isGateway = in_array($methodCode, ['MOMO', 'ZALOPAY'], true);

        try {
            return $this->db->transaction(function () use ($request, $quote, $methodCode, $isGateway): OrderData {
                $itemInputs = array_map(
                    fn ($line): CreateOrderItemInput => new CreateOrderItemInput(
                        productId: $line->productId,
                        productVariantId: $line->productVariantId,
                        productVariantUnitId: $line->productVariantUnitId,
                        sku: $line->sku,
                        barcode: $line->barcode,
                        productName: $line->productName,
                        variantName: $line->variantName,
                        variantAttributes: $line->variantAttributes,
                        unitName: $line->unitName,
                        conversionFactor: $line->conversionFactor,
                        priceListId: $line->priceListId,
                        quantity: $line->quantity,
                        unitPrice: $line->unitPrice,
                        discountAmount: $line->discountAmount,
                        orderDiscountAllocated: $line->orderDiscountAllocated,
                        lineTotal: $line->lineTotal,
                        netAmount: $line->netAmount,
                    ),
                    $quote->lines,
                );

                $order = $this->orderPort->createOrder(new CreateOrderInput(
                    channel: OrderChannel::ONLINE,
                    fulfilmentType: $request->fulfilmentType,
                    customerId: $quote->customer->id,
                    isWalkIn: false,
                    customerName: $quote->customer->name,
                    customerPhone: $quote->customer->phone,
                    customerEmail: $quote->customer->email,
                    customerGroupId: $quote->customer->customerGroupId,
                    customerGroupCode: $quote->customer->customerGroupCode,
                    customerGroupName: $quote->customer->customerGroupName,
                    priceListId: $quote->priceListId,
                    priceListCode: $quote->priceListCode,
                    priceListName: $quote->priceListName,
                    deliveryRecipientName: $request->deliveryRecipientName ?? $quote->customer->name,
                    deliveryPhone: $request->deliveryPhone ?? $quote->customer->phone,
                    deliveryAddress: $request->deliveryAddress,
                    deliveryWard: $request->deliveryWard,
                    deliveryDistrict: $request->deliveryDistrict,
                    deliveryProvince: $request->deliveryProvince,
                    status: OrderStatus::PENDING,
                    paymentStatus: OrderPaymentStatus::UNPAID,
                    inventoryStatus: OrderInventoryStatus::RESERVED,
                    debtStatus: OrderDebtStatus::NONE,
                    paymentMethodCode: $methodCode,
                    itemsSubtotal: $quote->itemsSubtotal,
                    itemsDiscountTotal: $quote->itemsDiscountTotal,
                    orderDiscountAmount: $quote->orderDiscountAmount,
                    shippingFee: $quote->shippingFee,
                    grandTotal: $quote->grandTotal,
                    costTotal: '0.00',
                    items: $itemInputs,
                    note: $request->note,
                    idempotencyKey: $request->idempotencyKey,
                    paymentExpiresAt: $isGateway ? $this->time->now()->addMinutes(15) : null,
                    createdByAdminId: $request->actorAdminId,
                    actorName: $request->actorName ?? $quote->customer->name,
                ));

                $reserveLines = [];
                foreach ($order->items as $item) {
                    $reserveLines[] = [
                        'variant_unit_id' => $item->productVariantUnitId,
                        'quantity' => $item->quantity,
                        'reference_line_id' => $item->id,
                    ];
                }

                $this->stockAllocator->reserve(
                    referenceType: 'ORDER',
                    referenceId: $order->id,
                    lines: $reserveLines,
                    idempotencyKey: $request->idempotencyKey !== null ? IdempotencyKeys::derive($request->idempotencyKey, 'RES-') : null,
                    actorAdminId: $request->actorAdminId,
                );

                if ($isGateway) {
                    $this->payments->createPendingGatewayPayment(
                        orderId: $order->id,
                        gatewayCode: $methodCode,
                        returnUrl: $request->returnUrl ?? url('/'),
                        ipnUrl: $request->ipnUrl ?? url('/webhooks/payments/'.strtolower($methodCode).'/ipn'),
                        idempotencyKey: $request->idempotencyKey !== null ? IdempotencyKeys::derive($request->idempotencyKey, 'GW-') : null,
                    );
                }

                return $this->orderDirectory->find($order->id) ?? $order;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two submissions of the same checkout raced: the loser hit the unique idempotency key.
            // Its transaction is rolled back, so hand back the order the winner committed.
            $existing = $request->idempotencyKey !== null ? $this->orderDirectory->findByIdempotencyKey($request->idempotencyKey) : null;

            return $existing ?? throw $e;
        }
    }
}
