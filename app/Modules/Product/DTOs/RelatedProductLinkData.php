<?php

declare(strict_types=1);

namespace App\Modules\Product\DTOs;

use App\Modules\Product\Enums\ProductStatus;

final readonly class RelatedProductLinkData
{
    public function __construct(
        public int $id,
        public int $productId,
        public int $relatedProductId,
        public string $relatedProductName,
        public string $relatedProductSlug,
        public ProductStatus $relatedProductStatus,
        public bool $isSoftDeleted,
        public ?string $primaryImagePath,
        public int $sortOrder,
    ) {}
}
