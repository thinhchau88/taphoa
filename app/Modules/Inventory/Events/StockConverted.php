<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Events;

final readonly class StockConverted
{
    public function __construct(
        public int $stockConversionId,
        public string $code,
        public bool $isReversal = false,
    ) {}
}
