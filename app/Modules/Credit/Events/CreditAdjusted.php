<?php

declare(strict_types=1);

namespace App\Modules\Credit\Events;

final readonly class CreditAdjusted
{
    public function __construct(
        public int $customerId,
        public int $transactionId,
        public string $amount,
        public string $newBalance,
    ) {}
}
