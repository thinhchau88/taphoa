<?php

declare(strict_types=1);

namespace App\Modules\Customer\Events;

final readonly class CustomerGroupChanged
{
    public function __construct(
        public int $customerId,
        public int $fromGroupId,
        public int $toGroupId,
        public int $changedByAdminId,
    ) {}
}
