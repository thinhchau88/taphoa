<?php

declare(strict_types=1);

namespace App\Modules\Payment\DTOs;

final readonly class PaymentGatewayTransactionData
{
    public function __construct(
        public int $id,
        public int $paymentId,
        public string $gateway,
        public string $requestType,
        public string $merchantRef,
        public ?string $gatewayTransId,
        public string $amount,
        public string $status,
        public ?string $payUrl,
    ) {}
}
