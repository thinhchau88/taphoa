<?php

declare(strict_types=1);

namespace App\Modules\Sales\DTOs;

final readonly class SalePaymentInput
{
    public function __construct(
        public string $methodCode,
        public string $amount,
        public ?string $tenderedAmount = null,
        public ?string $referenceNo = null,
    ) {}
}
