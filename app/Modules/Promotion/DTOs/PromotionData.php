<?php

declare(strict_types=1);

namespace App\Modules\Promotion\DTOs;

final readonly class PromotionData
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public ?string $description,
        public string $discountType,
        public string $discountValue,
        public string $minOrderAmount,
    ) {}
}
