<?php

declare(strict_types=1);

namespace App\Modules\Sales\DTOs;

final readonly class SaleLineInput
{
    public function __construct(
        public int $variantUnitId,
        public int $quantity,
        public string $manualDiscountAmount = '0.00',
    ) {}
}
