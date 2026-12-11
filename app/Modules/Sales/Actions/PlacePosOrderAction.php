<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Credit\Contracts\CreditLedger;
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
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;

final class PlacePosOrderAction
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly BusinessTime $time,
        private readonly SaleQuoteService $quoteService,
        private readonly OrderDirectory $orderDirectory,
        private readonly OrderPort $orderPort,
        private readonly StockAllocator $stockAllocator,
        private readonly PaymentProcessor $payments,
        private readonly CreditLedger $credit,
    ) {}

    public function execute(PlaceSaleRequest $request): OrderData
    {
        if ($request->idempotencyKey !== null) {
            $existing = $this->orderDirectory->findByIdempotencyKey($request->idempotencyKey);
            if ($existing !== null) {
                return $existing;
            }
        }

        $quote = $this->quoteService->quote($request);
        $grandTotal = Money::fromDecimal($quote->grandTotal);

        $sumTenderedApplied = Money::zero();
        foreach ($request->payments as $paymentInput) {
            $amt = Money::fromDecimal($paymentInput->amount);
            if ($amt->amount() <= 0) {
                throw new BusinessException('Số tiền thanh toán tại quầy phải lớn hơn 0.', 'sales.invalid_pos_payment');
            }
            $sumTenderedApplied = $sumTenderedApplied->add($amt);
        }

        if ($sumTenderedApplied->greaterThan($grandTotal)) {
            throw new BusinessException('Tổng tiền thanh toán vượt quá tổng giá trị đơn hàng.', 'sales.pos_overpayment');
        }

        $unpaidRemainder = $grandTotal->subtract($sumTenderedApplied);
        if ($unpaidRemainder->amount() > 0) {
            if ($quote->customer->isWalkIn) {
                throw new BusinessException('Khách lẻ tại quầy phải thanh toán đủ 100%, không được ghi nợ.', 'sales.walk_in_credit_forbidden');
            }
            if (! $quote->customer->creditEnabled) {
                throw new BusinessException('Khách hàng chưa được bật công nợ cho phần tiền còn thiếu.', 'sales.credit_not_enabled');
            }
        }

        $primaryMethod = $request->payments !== []
            ? strtoupper($request->payments[0]->methodCode)
            : strtoupper($request->paymentMethodCode !== '' ? $request->paymentMethodCode : 'CREDIT');

        try {
            return $this->db->transaction(function () use ($request, $quote, $primaryMethod, $unpaidRemainder): OrderData {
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

                $now = $this->time->now();

                $order = $this->orderPort->createOrder(new CreateOrderInput(
                    channel: OrderChannel::POS,
                    fulfilmentType: FulfilmentType::COUNTER,
                    customerId: $quote->customer->id,
                    isWalkIn: $quote->customer->isWalkIn,
                    customerName: $quote->customer->name,
                    customerPhone: $quote->customer->phone,
                    customerEmail: $quote->customer->email,
                    customerGroupId: $quote->customer->customerGroupId,
                    customerGroupCode: $quote->customer->customerGroupCode,
                    customerGroupName: $quote->customer->customerGroupName,
                    priceListId: $quote->priceListId,
                    priceListCode: $quote->priceListCode,
                    priceListName: $quote->priceListName,
                    deliveryRecipientName: null,
                    deliveryPhone: null,
                    deliveryAddress: null,
                    deliveryWard: null,
                    deliveryDistrict: null,
                    deliveryProvince: null,
                    status: OrderStatus::COMPLETED,
                    paymentStatus: OrderPaymentStatus::UNPAID,
                    inventoryStatus: OrderInventoryStatus::ISSUED,
                    debtStatus: OrderDebtStatus::NONE,
                    paymentMethodCode: $primaryMethod,
                    itemsSubtotal: $quote->itemsSubtotal,
                    itemsDiscountTotal: $quote->itemsDiscountTotal,
                    orderDiscountAmount: $quote->orderDiscountAmount,
                    shippingFee: $quote->shippingFee,
                    grandTotal: $quote->grandTotal,
                    costTotal: '0.00',
                    items: $itemInputs,
                    note: $request->note,
                    idempotencyKey: $request->idempotencyKey,
                    revenueDate: $this->time->businessDate($now),
                    createdByAdminId: $request->actorAdminId,
                    actorName: $request->actorName,
                ));

                $issueLines = [];
                foreach ($order->items as $item) {
                    $issueLines[] = [
                        'variant_unit_id' => $item->productVariantUnitId,
                        'quantity' => $item->quantity,
                        'reference_line_id' => $item->id,
                    ];
                }

                $pieces = $this->stockAllocator->allocateAndIssue(
                    referenceType: 'ORDER',
                    referenceId: $order->id,
                    lines: $issueLines,
                    actorAdminId: $request->actorAdminId,
                );

                $this->orderPort->recordItemAllocations($order->id, $pieces);

                foreach ($request->payments as $index => $paymentInput) {
                    $this->payments->recordOrderPayment(
                        orderId: $order->id,
                        methodCode: $paymentInput->methodCode,
                        amount: $paymentInput->amount,
                        tenderedAmount: $paymentInput->tenderedAmount,
                        referenceNo: $paymentInput->referenceNo,
                        idempotencyKey: $request->idempotencyKey !== null ? IdempotencyKeys::derive($request->idempotencyKey, '', "-P{$index}") : null,
                        actorAdminId: $request->actorAdminId,
                        note: 'Thanh toán tại quầy POS',
                    );
                }

                if ($unpaidRemainder->amount() > 0) {
                    $this->credit->postOrderDebt(
                        orderId: $order->id,
                        customerId: $quote->customer->id,
                        amount: $unpaidRemainder->toDecimal(),
                        actorAdminId: $request->actorAdminId,
                        actorName: $request->actorName,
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
