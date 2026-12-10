<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Events;

final readonly class GoodsReceived
{
    public function __construct(
        public int $goodsReceiptId,
        public string $code,
    ) {}
}
