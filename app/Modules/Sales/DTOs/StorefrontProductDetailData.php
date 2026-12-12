<?php

declare(strict_types=1);

namespace App\Modules\Sales\DTOs;

use App\Modules\Pricing\DTOs\ResolvedPrice;
use App\Modules\Product\DTOs\ProductData;
use App\Modules\Promotion\DTOs\ResolvedProductDiscount;

/**
 * @param  array<int, ResolvedPrice>  $unitPrices  keyed by product_variant_unit_id
 * @param  array<int, ResolvedProductDiscount>  $unitDiscounts  keyed by product_variant_unit_id
 */
final readonly class StorefrontProductDetailData
{
    /**
     * @param  array<int, ResolvedPrice>  $unitPrices
     * @param  array<int, ResolvedProductDiscount>  $unitDiscounts
     */
    public function __construct(
        public ProductData $product,
        public array $unitPrices,
        public array $unitDiscounts = [],
    ) {}
}
