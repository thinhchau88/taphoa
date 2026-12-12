<?php

declare(strict_types=1);

namespace App\Modules\Promotion\DTOs;

use App\Modules\Promotion\Enums\DiscountType;
use Carbon\CarbonImmutable;

final readonly class ProductDiscountData
{
    public function __construct(
        public int $id,
        public int $productId,
        public string $productName,
        public ?int $productVariantId,
        public ?int $productVariantUnitId,
        public ?string $unitLabel,
        public DiscountType $discountType,
        public string $discountValue,
        public ?CarbonImmutable $startsAt,
        public ?CarbonImmutable $endsAt,
        public bool $isActive,
        public CarbonImmutable $createdAt,
        public CarbonImmutable $updatedAt,
    ) {}
}
