<?php

declare(strict_types=1);

namespace App\Modules\Pricing\DTOs;

use Carbon\CarbonInterface;

final readonly class PriceListData
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public ?string $description,
        public bool $isBase,
        public string $currency,
        public ?CarbonInterface $startsAt,
        public ?CarbonInterface $endsAt,
        public bool $isActive,
    ) {}
}
