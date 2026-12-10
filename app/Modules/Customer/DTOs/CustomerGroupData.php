<?php

declare(strict_types=1);

namespace App\Modules\Customer\DTOs;

final readonly class CustomerGroupData
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public int $defaultPriceListId,
        public bool $isRegistrationDefault,
    ) {}
}
