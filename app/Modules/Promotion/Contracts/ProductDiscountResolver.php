<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Contracts;

use App\Modules\Promotion\DTOs\ResolvedProductDiscount;
use App\Shared\Money\Money;
use Carbon\CarbonInterface;

interface ProductDiscountResolver
{
    public function resolveForUnit(
        int $productId,
        int $variantUnitId,
        Money $resolvedUnitPrice,
        ?CarbonInterface $at = null,
    ): ?ResolvedProductDiscount;

    /**
     * Batched resolution keyed by variant_unit_id (omits units with no active discount).
     * Precedence: unit-specific overrides product-wide; never stacks multiple product discounts.
     *
     * @param  list<array{product_id: int, variant_unit_id: int, unit_price: Money}>  $targets
     * @return array<int, ResolvedProductDiscount>
     */
    public function resolveMany(array $targets, ?CarbonInterface $at = null): array;
}
