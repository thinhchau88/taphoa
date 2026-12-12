<?php

declare(strict_types=1);

namespace App\Modules\Promotion\DTOs;

/** One cart/bill line as seen by the promotion engine. Prices are decimal strings (VND). */
final readonly class PromotionLineInput
{
    public function __construct(
        public int $productId,
        public int $variantUnitId,
        public int $quantity,
        public string $unitPrice,
        public ?string $lineTotal = null,
    ) {}
}
