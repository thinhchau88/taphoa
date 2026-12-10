<?php

declare(strict_types=1);

namespace App\Modules\Order\DTOs;

/**
 * Order figures of one customer. `totalPurchased` counts COMPLETED orders only,
 * as grand total minus returned amount (cancelled and in-progress orders are
 * excluded, see docs/financial-calculations.md).
 */
final readonly class CustomerOrderStats
{
    public function __construct(
        public int $orderCount,
        public int $completedCount,
        public int $cancelledCount,
        public int $openCount,
        public string $totalPurchased,
        public ?string $lastOrderedAt,
    ) {}
}
