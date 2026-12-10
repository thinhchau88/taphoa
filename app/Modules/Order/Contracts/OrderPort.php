<?php

declare(strict_types=1);

namespace App\Modules\Order\Contracts;

use App\Modules\Inventory\DTOs\ReservationPieceData;
use App\Modules\Order\DTOs\CreateOrderInput;
use App\Modules\Order\DTOs\OrderData;
use App\Modules\Order\Enums\OrderStatus;

interface OrderPort
{
    public function createOrder(CreateOrderInput $input): OrderData;

    /**
     * @param  list<ReservationPieceData>  $pieces
     */
    public function recordItemAllocations(int $orderId, array $pieces): OrderData;

    public function lockOrder(int $orderId): OrderData;

    public function applyPaymentDelta(int $orderId, string $amountDelta): OrderData;

    public function markPaymentFailed(int $orderId): OrderData;

    public function applyRefundDelta(int $orderId, string $refundAmountDelta): OrderData;

    public function applyDebtPosted(int $orderId, string $creditAmount): OrderData;

    public function applyDebtRepayment(int $orderId, string $allocatedAmount, bool $receivableSettled): OrderData;

    public function applyDebtReversal(int $orderId, string $reversedAmount, bool $receivableReopened): OrderData;

    public function applyDebtWrittenOff(int $orderId): OrderData;

    public function transitionStatus(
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
