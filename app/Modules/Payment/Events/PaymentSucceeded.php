<?php

declare(strict_types=1);

namespace App\Modules\Payment\Events;

final readonly class PaymentSucceeded
{
    public function __construct(
        public int $paymentId,
        public string $paymentCode,
        public ?int $orderId,
        public string $amount,
        public string $methodCode,
    ) {}
}
