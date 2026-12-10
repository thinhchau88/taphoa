<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Order\DTOs\OrderData;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Sales\Actions\PlaceOnlineOrderAction;
use App\Modules\Sales\Actions\PlacePosOrderAction;
use App\Modules\Sales\Contracts\SaleCheckout;
use App\Modules\Sales\DTOs\PlaceSaleRequest;
use App\Modules\Sales\DTOs\SaleQuoteData;

final class SalesCoordinator implements SaleCheckout
{
    public function __construct(
        private readonly SaleQuoteService $quoteService,
        private readonly PlaceOnlineOrderAction $onlineOrder,
        private readonly PlacePosOrderAction $posOrder,
        private readonly OrderWorkflowCoordinator $workflow,
    ) {}

    public function quote(PlaceSaleRequest $request): SaleQuoteData
    {
        return $this->quoteService->quote($request);
    }

    public function placeOnlineOrder(PlaceSaleRequest $request): OrderData
    {
        return $this->onlineOrder->execute($request);
    }

    public function placePosOrder(PlaceSaleRequest $request): OrderData
    {
        return $this->posOrder->execute($request);
    }

    public function transitionOrder(
        int $orderId,
        OrderStatus $toStatus,
        ?int $actorAdminId = null,
        ?string $actorName = null,
        ?string $note = null,
    ): OrderData {
        return $this->workflow->transitionOrder($orderId, $toStatus, $actorAdminId, $actorName, $note);
    }

    public function cancelOrder(
        int $orderId,
        string $reason,
        string $actorType,
        ?int $actorId = null,
        ?string $actorName = null,
    ): OrderData {
        return $this->workflow->cancelOrder($orderId, $reason, $actorType, $actorId, $actorName);
    }
}
