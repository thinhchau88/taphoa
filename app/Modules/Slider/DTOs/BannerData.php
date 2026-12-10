<?php

declare(strict_types=1);

namespace App\Modules\Slider\DTOs;

use Carbon\CarbonImmutable;

final readonly class BannerData
{
    public function __construct(
        public int $id,
        public string $position,
        public string $title,
        public ?string $subtitle,
        public ?string $imagePath,
        public ?string $linkUrl,
        public ?string $buttonText,
        public int $sortOrder,
        public bool $isActive = true,
        public ?CarbonImmutable $startsAt = null,
        public ?CarbonImmutable $endsAt = null,
    ) {}
}
