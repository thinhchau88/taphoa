<?php

declare(strict_types=1);

namespace App\Modules\Sales\DTOs;

use App\Modules\Pricing\DTOs\ResolvedPrice;
use App\Modules\Product\DTOs\ProductData;

/**
 * @param  array<int, ResolvedPrice>  $unitPrices  keyed by product_variant_unit_id
 */
final readonly class StorefrontProductDetailData
{
    /**
     * @param  array<int, ResolvedPrice>  $unitPrices
     */
    public function __construct(
        public ProductData $product,
        public array $unitPrices,
    ) {}
}
