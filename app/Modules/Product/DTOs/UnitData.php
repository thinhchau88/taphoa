<?php

declare(strict_types=1);

namespace App\Modules\Product\DTOs;

final readonly class UnitData
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public string $symbol,
        public int $usageCount = 0,
    ) {}
}
