<?php

declare(strict_types=1);

namespace App\Modules\Promotion\DTOs;

use App\Modules\Promotion\Enums\PromotionScope;
use Carbon\CarbonInterface;

final readonly class PromotionData
{
    /**
     * @param  list<int>  $productIds
     * @param  list<int>  $categoryIds
     * @param  list<int>  $customerGroupIds
     */
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public ?string $description,
        public string $discountType,
        public string $discountValue,
        public string $minOrderAmount,
        public PromotionScope $scope = PromotionScope::ORDER,
        public bool $isStackable = false,
        public bool $appliesToAllGroups = true,
        public ?int $usageLimitTotal = null,
        public ?int $usageLimitPerCustomer = null,
        public int $usedCount = 0,
        public bool $isActive = true,
        public ?CarbonInterface $startsAt = null,
        public ?CarbonInterface $endsAt = null,
        public array $productIds = [],
        public array $categoryIds = [],
        public array $customerGroupIds = [],
    ) {}
}
