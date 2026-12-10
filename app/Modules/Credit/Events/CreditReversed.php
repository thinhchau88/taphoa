<?php

declare(strict_types=1);

namespace App\Modules\Credit\Events;

final readonly class CreditReversed
{
    public function __construct(
        public int $customerId,
        public int $reversalTransactionId,
        public int $reversedTransactionId,
        public string $newBalance,
    ) {}
}
