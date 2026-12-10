<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Events;

/**
 * @param  list<int>  $variantUnitIds
 */
final readonly class StockLevelChanged
{
    /**
     * @param  list<int>  $variantUnitIds
     */
    public function __construct(
        public array $variantUnitIds,
    ) {}
}
