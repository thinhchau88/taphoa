<?php

declare(strict_types=1);

namespace App\Modules\Customer\DTOs;

use Carbon\CarbonInterface;

final readonly class CustomerGroupHistoryData
{
    public function __construct(
        public int $id,
        public int $customerId,
        public ?int $fromGroupId,
        public ?string $fromGroupName,
        public int $toGroupId,
        public string $toGroupName,
        public ?int $changedByAdminId,
        public ?string $changedByAdminName,
        public ?string $reason,
        public CarbonInterface $createdAt,
    ) {}
}
