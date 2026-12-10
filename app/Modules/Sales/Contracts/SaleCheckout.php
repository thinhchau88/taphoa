<?php

declare(strict_types=1);

namespace App\Modules\Sales\Contracts;

use App\Modules\Order\DTOs\OrderData;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Sales\DTOs\PlaceSaleRequest;
use App\Modules\Sales\DTOs\SaleQuoteData;

interface SaleCheckout
{
    public function quote(PlaceSaleRequest $request): SaleQuoteData;

    public function placeOnlineOrder(PlaceSaleRequest $request): OrderData;

    public function placePosOrder(PlaceSaleRequest $request): OrderData;

    public function transitionOrder(
        int $orderId,
        OrderStatus $toStatus,
        ?int $actorAdminId = null,
        ?string $actorName = null,
        ?string $note = null,
    ): OrderData;

    public function cancelOrder(
        int $orderId,
        string $reason,
        string $actorType,
        ?int $actorId = null,
        ?string $actorName = null,
    ): OrderData;
}
