<?php

declare(strict_types=1);

namespace App\Modules\Payment\DTOs;

use App\Modules\Payment\Enums\PaymentDirection;
use App\Modules\Payment\Enums\PaymentPurpose;
use App\Modules\Payment\Enums\PaymentStatus;
use Carbon\CarbonInterface;

final readonly class PaymentData
{
    public function __construct(
        public int $id,
        public string $code,
        public ?int $orderId,
        public ?int $customerId,
        public ?int $refundId,
        public PaymentDirection $direction,
        public PaymentPurpose $purpose,
        public string $paymentMethodCode,
        public PaymentStatus $status,
        public string $amount,
        public ?string $tenderedAmount,
        public ?string $changeAmount,
        public ?string $referenceNo,
        public ?string $note,
        public ?CarbonInterface $paidAt,
        public ?string $businessDate,
        public ?CarbonInterface $expiresAt,
        public ?PaymentGatewayTransactionData $gatewayTransaction = null,
    ) {}
}
