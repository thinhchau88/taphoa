<?php

declare(strict_types=1);

namespace App\Modules\Brand\Events;

final readonly class BrandChanged
{
    public function __construct(
        public int $brandId,
        public string $action,
    ) {}
}
