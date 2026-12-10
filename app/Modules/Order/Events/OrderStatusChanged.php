<?php

declare(strict_types=1);

namespace App\Modules\Order\Events;

final readonly class OrderStatusChanged
{
    public function __construct(
        public int $orderId,
        public string $orderCode,
        public string $fromStatus,
        public string $toStatus,
    ) {}
}
