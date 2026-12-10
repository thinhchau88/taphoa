<?php

declare(strict_types=1);

namespace App\Modules\Payment\Events;

final readonly class RefundCreated
{
    public function __construct(
        public int $refundId,
        public string $refundCode,
        public int $orderId,
        public string $amount,
    ) {}
}
