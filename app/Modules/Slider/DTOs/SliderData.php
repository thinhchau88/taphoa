<?php

declare(strict_types=1);

namespace App\Modules\Slider\DTOs;

final readonly class SliderData
{
    public function __construct(
        public int $id,
        public string $title,
        public ?string $subtitle,
        public ?string $imagePath,
        public ?string $linkUrl,
        public ?string $buttonText,
        public int $sortOrder,
    ) {}
}
