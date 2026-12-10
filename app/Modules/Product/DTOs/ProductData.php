<?php

declare(strict_types=1);

namespace App\Modules\Product\DTOs;

use App\Modules\Product\Enums\ProductStatus;
use App\Modules\Product\Enums\ProductType;

/**
 * @param  list<ProductVariantData>  $variants
 * @param  list<ProductImageData>  $images
 */
final readonly class ProductData
{
    /**
     * @param  list<ProductVariantData>  $variants
     * @param  list<ProductImageData>  $images
     */
    public function __construct(
        public int $id,
        public int $categoryId,
        public string $categoryName,
        public ?int $brandId,
        public ?string $brandName,
        public string $name,
        public string $slug,
        public ?string $shortDescription,
        public ?string $description,
        public ProductType $productType,
        public bool $trackExpiry,
        public int $minShelfLifeDays,
        public ?int $nearExpiryWarningDays,
        public bool $isReturnable,
        public ProductStatus $status,
        public bool $isFeatured,
        public ?string $metaTitle,
        public ?string $metaDescription,
        public array $variants = [],
        public array $images = [],
        public int $featuredSortOrder = 0,
    ) {}

    public function primaryImagePath(): ?string
    {
        foreach ($this->images as $image) {
            if ($image->isPrimary) {
                return $image->path;
            }
        }

        return $this->images === [] ? null : $this->images[0]->path;
    }

    public function defaultVariant(): ?ProductVariantData
    {
        foreach ($this->variants as $variant) {
            if ($variant->isDefault) {
                return $variant;
            }
        }

        return $this->variants[0] ?? null;
    }
}
