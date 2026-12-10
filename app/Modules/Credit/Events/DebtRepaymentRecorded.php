<?php

declare(strict_types=1);

namespace App\Modules\Credit\Events;

final readonly class DebtRepaymentRecorded
{
    public function __construct(
        public int $customerId,
        public int $paymentId,
        public string $amount,
        public string $newBalance,
    ) {}
}
