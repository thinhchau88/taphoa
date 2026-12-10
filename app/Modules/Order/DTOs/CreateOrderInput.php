<?php

declare(strict_types=1);

namespace App\Modules\Order\DTOs;

use App\Modules\Order\Enums\FulfilmentType;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Order\Enums\OrderDebtStatus;
use App\Modules\Order\Enums\OrderInventoryStatus;
use App\Modules\Order\Enums\OrderPaymentStatus;
use App\Modules\Order\Enums\OrderStatus;
use Carbon\CarbonInterface;

final readonly class CreateOrderInput
{
    /**
     * @param  list<CreateOrderItemInput>  $items
     */
    public function __construct(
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
        public string $costTotal,
        public array $items,
        public ?string $note = null,
        public ?string $idempotencyKey = null,
        public ?CarbonInterface $paymentExpiresAt = null,
        public ?string $revenueDate = null,
        public ?int $createdByAdminId = null,
        public ?string $actorName = null,
    ) {}
}
