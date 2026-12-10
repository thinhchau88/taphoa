<?php

declare(strict_types=1);

namespace App\Modules\Customer\DTOs;

use App\Modules\Customer\Enums\CustomerStatus;
use Carbon\CarbonInterface;

final readonly class CustomerData
{
    public function __construct(
        public int $id,
        public string $code,
        public int $customerGroupId,
        public string $customerGroupCode,
        public string $customerGroupName,
        public ?int $priceListId,
        public int $defaultPriceListId,
        public string $name,
        public ?string $phone,
        public ?string $email,
        public bool $isWalkIn,
        public bool $creditEnabled,
        public CustomerStatus $status,
        public ?CarbonInterface $lastLoginAt,
    ) {}
}
