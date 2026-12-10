<?php

declare(strict_types=1);

namespace App\Modules\Product\DTOs;

final readonly class AttributeValueData
{
    public function __construct(
        public int $id,
        public int $attributeId,
        public string $value,
        public string $slug,
        public ?string $colorHex,
        public int $sortOrder,
    ) {}
}
