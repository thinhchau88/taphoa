<?php

declare(strict_types=1);

namespace App\Modules\Product\Events;

final readonly class ProductChanged
{
    public function __construct(
        public int $productId,
        public string $action,
    ) {}
}
