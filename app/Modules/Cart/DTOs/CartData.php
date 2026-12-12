<?php

declare(strict_types=1);

namespace App\Modules\Cart\DTOs;

final readonly class CartData
{
    /**
     * @param  list<CartItemData>  $items
     * @param  list<string>  $unavailableNotices
     */
    public function __construct(
        public ?int $cartId,
        public int $itemCount,
        public int $totalQuantity,
        public string $subtotal,
        public array $items,
        public array $unavailableNotices = [],
        public ?string $itemsGrossSubtotal = null,
        public string $productDiscountTotal = '0.00',
    ) {}
}
