<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Credit\Contracts\CreditLedger;
use App\Modules\Order\Contracts\OrderDirectory;
use App\Modules\Order\Contracts\OrderPort;
use App\Modules\Order\DTOs\OrderData;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\Payment\Enums\RefundReasonType;
use App\Shared\Money\Money;
use Illuminate\Database\ConnectionInterface;

final class OrderWorkflowCoordinator
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly OrderDirectory $orderDirectory,
        private readonly OrderPort $orderPort,
        private readonly CreditLedger $credit,
        private readonly PaymentProcessor $payments,
    ) {}

    public function transitionOrder(
        int $orderId,
        OrderStatus $toStatus,
        ?int $actorAdminId = null,
        ?string $actorName = null,
        ?string $note = null,
    ): OrderData {
        return $this->db->transaction(function () use ($orderId, $toStatus, $actorAdminId, $actorName, $note): OrderData {
            $order = $this->orderPort->transitionStatus($orderId, $toStatus, $actorAdminId, $actorName, $note);

            if ($toStatus === OrderStatus::COMPLETED && $order->paymentMethodCode === 'CREDIT') {
                $outstanding = Money::fromDecimal($order->outstandingAmount());
                if ($outstanding->amount() > 0) {
                    $this->credit->postOrderDebt(
                        orderId: $order->id,
                        customerId: $order->customerId,
                        amount: $outstanding->toDecimal(),
                        actorAdminId: $actorAdminId,
                        actorName: $actorName,
                    );
                }
            }

            return $this->orderDirectory->find($order->id) ?? $order;
        });
    }

    public function cancelOrder(
        int $orderId,
        string $reason,
        string $actorType,
        ?int $actorId = null,
        ?string $actorName = null,
    ): OrderData {
        return $this->db->transaction(function () use ($orderId, $reason, $actorType, $actorId, $actorName): OrderData {
            $order = $this->orderPort->cancelOrder($orderId, $reason, $actorType, $actorId, $actorName);

            $netPaid = Money::fromDecimal($order->netPaidAmount());
            if ($netPaid->amount() > 0) {
                $this->payments->createRefundObligation(
                    orderId: $order->id,
                    customerId: $order->customerId,
                    amount: $netPaid->toDecimal(),
                    reasonType: RefundReasonType::CANCELLATION,
                    reason: "Hoàn tiền do hủy đơn {$order->code}: {$reason}",
                    actorAdminId: $actorId,
                );
            }

            return $this->orderDirectory->find($order->id) ?? $order;
        });
    }
}
