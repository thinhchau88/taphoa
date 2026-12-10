<?php

declare(strict_types=1);

namespace App\Modules\Product\DTOs;

final readonly class ProductImageData
{
    public function __construct(
        public int $id,
        public int $productId,
        public ?int $productVariantId,
        public string $path,
        public ?string $altText,
        public int $sortOrder,
        public bool $isPrimary,
    ) {}
}
