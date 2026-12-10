<?php

declare(strict_types=1);

namespace App\Modules\Customer\Events;

final readonly class CustomerRegistered
{
    public function __construct(
        public int $customerId,
        public int $customerGroupId,
    ) {}
}
