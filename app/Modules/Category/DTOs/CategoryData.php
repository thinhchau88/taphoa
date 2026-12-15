<?php

declare(strict_types=1);

namespace App\Modules\Category\DTOs;

final readonly class CategoryData
{
    public function __construct(
        public int $id,
        public ?int $parentId,
        public ?string $parentName,
        public string $name,
        public string $slug,
        public ?string $description,
        public ?string $imagePath,
        public int $depth,
        public string $path,
        public int $sortOrder,
        public bool $isActive,
        public bool $isFeatured,
        public int $featuredSortOrder,
        public ?string $metaTitle,
        public ?string $metaDescription,
        public ?string $bannerPath = null,
    ) {}
}
