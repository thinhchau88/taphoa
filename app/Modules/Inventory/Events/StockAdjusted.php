<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Events;

final readonly class StockAdjusted
{
    public function __construct(
        public int $stockAdjustmentId,
        public string $code,
    ) {}
}
