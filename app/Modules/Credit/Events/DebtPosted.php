<?php

declare(strict_types=1);

namespace App\Modules\Credit\Events;

final readonly class DebtPosted
{
    public function __construct(
        public int $customerId,
        public int $orderId,
        public string $amount,
        public string $newBalance,
    ) {}
}
