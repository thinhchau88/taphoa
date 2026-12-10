<?php

declare(strict_types=1);

namespace App\Modules\Supplier\Events;

final readonly class PurchaseOrderPlaced
{
    public function __construct(
        public int $purchaseOrderId,
        public string $code,
    ) {}
}
