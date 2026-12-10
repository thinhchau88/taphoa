<?php

declare(strict_types=1);

namespace App\Modules\Cart\DTOs;

final readonly class CartData
{
    /**
     * @param  list<CartItemData>  $items
     */
    public function __construct(
        public ?int $cartId,
        public int $itemCount,
        public int $totalQuantity,
        public string $subtotal,
        public array $items,
    ) {}
}
