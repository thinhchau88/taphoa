<?php

declare(strict_types=1);

namespace App\Modules\Promotion\DTOs;

final readonly class PromotionResult
{
    public function __construct(
        public int $promotionId,
        public string $code,
        public string $discountAmount,
        public string $eligibleAmount,
    ) {}
}
