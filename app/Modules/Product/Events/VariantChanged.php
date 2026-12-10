<?php

declare(strict_types=1);

namespace App\Modules\Product\Events;

final readonly class VariantChanged
{
    public function __construct(
        public int $productId,
        public int $variantId,
        public string $action,
    ) {}
}
