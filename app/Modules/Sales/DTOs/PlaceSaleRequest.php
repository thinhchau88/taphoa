<?php

declare(strict_types=1);

namespace App\Modules\Sales\DTOs;

use App\Modules\Order\Enums\FulfilmentType;
use App\Modules\Order\Enums\OrderChannel;

final readonly class PlaceSaleRequest
{
    /**
     * @param  list<SaleLineInput>  $lines
     * @param  list<SalePaymentInput>  $payments
     */
    public function __construct(
        public OrderChannel $channel,
        public FulfilmentType $fulfilmentType,
        public int $customerId,
        public string $paymentMethodCode,
        public array $lines,
        public array $payments = [],
        public string $shippingFee = '0.00',
        public string $orderDiscountAmount = '0.00',
        public ?string $deliveryRecipientName = null,
        public ?string $deliveryPhone = null,
        public ?string $deliveryAddress = null,
        public ?string $deliveryWard = null,
        public ?string $deliveryDistrict = null,
        public ?string $deliveryProvince = null,
        public ?string $note = null,
        public ?string $idempotencyKey = null,
        public ?int $actorAdminId = null,
        public ?string $actorName = null,
        public ?string $returnUrl = null,
        public ?string $ipnUrl = null,
    ) {}
}
