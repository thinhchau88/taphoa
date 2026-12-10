<?php

declare(strict_types=1);

namespace App\Modules\Credit\DTOs;

final readonly class CreditAllocationData
{
    public function __construct(
        public int $id,
        public int $creditTransactionId,
        public int $customerDebtId,
        public string $amount,
    ) {}
}
