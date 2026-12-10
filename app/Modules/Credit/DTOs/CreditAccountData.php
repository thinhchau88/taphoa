<?php

declare(strict_types=1);

namespace App\Modules\Credit\DTOs;

use Carbon\CarbonInterface;

final readonly class CreditAccountData
{
    public function __construct(
        public int $id,
        public int $customerId,
        public string $balance,
        public string $totalCharged,
        public string $totalPaid,
        public int $lastSequenceNo,
        public ?CarbonInterface $lastTransactionAt,
    ) {}
}
