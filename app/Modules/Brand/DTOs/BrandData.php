<?php

declare(strict_types=1);

namespace App\Modules\Brand\DTOs;

final readonly class BrandData
{
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public ?string $logoPath,
        public ?string $description,
        public bool $isActive,
        public int $sortOrder,
    ) {}
}
