<?php

declare(strict_types=1);

namespace App\Modules\Payment\DTOs;

/** What a customer needs to pay one order by bank transfer. */
final readonly class BankTransferInfo
{
    public function __construct(
        public string $bankName,
        public string $accountNumber,
        public string $accountName,
        public string $reference,
        public string $amountDue,
    ) {}
}
