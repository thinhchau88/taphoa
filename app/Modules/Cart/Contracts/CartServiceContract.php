<?php

declare(strict_types=1);

namespace App\Modules\Cart\Contracts;

use App\Modules\Cart\DTOs\CartData;

interface CartServiceContract
{
    public function getCart(?int $customerId, ?string $sessionId): CartData;

    public function addItem(?int $customerId, ?string $sessionId, int $variantUnitId, int $quantity = 1): CartData;

    public function updateItem(?int $customerId, ?string $sessionId, int $variantUnitId, int $quantity): CartData;

    public function removeItem(?int $customerId, ?string $sessionId, int $variantUnitId): CartData;

    public function clear(?int $customerId, ?string $sessionId): CartData;

    public function mergeGuestCartIntoCustomer(string $sessionId, int $customerId): void;
}
