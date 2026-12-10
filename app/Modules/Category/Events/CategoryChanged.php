<?php

declare(strict_types=1);

namespace App\Modules\Category\Events;

final readonly class CategoryChanged
{
    public function __construct(
        public int $categoryId,
        public string $action,
    ) {}
}
