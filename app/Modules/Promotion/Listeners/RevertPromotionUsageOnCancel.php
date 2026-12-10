<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Listeners;

use App\Modules\Order\Events\OrderCancelled;
use App\Modules\Promotion\Contracts\PromotionDirectory;

final class RevertPromotionUsageOnCancel
{
    public function __construct(private readonly PromotionDirectory $promotions) {}

    public function handle(OrderCancelled $event): void
    {
        $this->promotions->revertForOrder($event->orderId);
    }
}
