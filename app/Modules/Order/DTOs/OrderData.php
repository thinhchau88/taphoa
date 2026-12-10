<?php

declare(strict_types=1);

namespace App\Modules\Order\DTOs;

use App\Modules\Order\Enums\FulfilmentType;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Order\Enums\OrderDebtStatus;
use App\Modules\Order\Enums\OrderInventoryStatus;
use App\Modules\Order\Enums\OrderPaymentStatus;
use App\Modules\Order\Enums\OrderStatus;
use App\Shared\Money\Money;
use Carbon\CarbonInterface;

final readonly class OrderData
{
    /**
     * @param  list<OrderItemData>  $items
     * @param  list<OrderStatusHistoryData>  $statusHistories
     */
    public function __construct(
        public int $id,
        public string $code,
        public OrderChannel $channel,
        public FulfilmentType $fulfilmentType,
        public int $customerId,
        public bool $isWalkIn,
        public string $customerName,
        public ?string $customerPhone,
        public ?string $customerEmail,
        public ?int $customerGroupId,
        public string $customerGroupCode,
        public string $customerGroupName,
        public ?int $priceListId,
        public string $priceListCode,
        public string $priceListName,
        public ?string $deliveryRecipientName,
        public ?string $deliveryPhone,
        public ?string $deliveryAddress,
        public ?string $deliveryWard,
        public ?string $deliveryDistrict,
        public ?string $deliveryProvince,
        public OrderStatus $status,
        public OrderPaymentStatus $paymentStatus,
        public OrderInventoryStatus $inventoryStatus,
        public OrderDebtStatus $debtStatus,
        public string $paymentMethodCode,
        public string $itemsSubtotal,
        public string $itemsDiscountTotal,
        public string $orderDiscountAmount,
        public string $shippingFee,
        public string $grandTotal,
        public string $paidAmount,
        public string $refundedAmount,
        public string $returnedAmount,
        public string $creditAmount,
        public string $costTotal,
        public ?string $note,
        public ?string $cancellationReason,
        public CarbonInterface $orderedAt,
        public ?CarbonInterface $confirmedAt,
        public ?CarbonInterface $shippedAt,
        public ?CarbonInterface $deliveredAt,
        public ?CarbonInterface $completedAt,
        public ?CarbonInterface $cancelledAt,
        public ?CarbonInterface $paymentExpiresAt,
        public ?string $revenueDate,
        public array $items = [],
        public array $statusHistories = [],
    ) {}

    public function netPaidAmount(): string
    {
        $paid = Money::fromDecimal($this->paidAmount);
        $refunded = Money::fromDecimal($this->refundedAmount);

        return $paid->subtract($refunded)->toDecimal();
    }

    public function dueTotal(): string
    {
        $grand = Money::fromDecimal($this->grandTotal);
        $returned = Money::fromDecimal($this->returnedAmount);
        $due = $grand->subtract($returned);

        return $due->amount() > 0 ? $due->toDecimal() : Money::zero()->toDecimal();
    }

    public function outstandingAmount(): string
    {
        $due = Money::fromDecimal($this->dueTotal());
        $netPaid = Money::fromDecimal($this->netPaidAmount());
        $outstanding = $due->subtract($netPaid);

        return $outstanding->amount() > 0 ? $outstanding->toDecimal() : Money::zero()->toDecimal();
    }
}
