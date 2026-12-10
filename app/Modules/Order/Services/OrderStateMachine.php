<?php

declare(strict_types=1);

namespace App\Modules\Order\Services;

use App\Modules\Order\Enums\FulfilmentType;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Order\Enums\OrderPaymentStatus;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Order\Models\Order;
use App\Shared\Exceptions\BusinessException;

final class OrderStateMachine
{
    public function assertCanTransition(Order $order, OrderStatus $toStatus): void
    {
        if ($order->status === OrderStatus::CANCELLED) {
            throw new BusinessException(
                "Đơn hàng {$order->code} đã ở trạng thái Đã hủy, không thể chuyển tiếp.",
                'order.terminal_status',
            );
        }

        if ($order->status === OrderStatus::COMPLETED) {
            if ($toStatus === OrderStatus::CANCELLED && $order->channel === OrderChannel::POS) {
                return;
            }

            throw new BusinessException(
                "Đơn hàng {$order->code} đang ở trạng thái {$order->status->label()}, không thể chuyển tiếp.",
                'order.terminal_status',
            );
        }

        if (! in_array($toStatus, $order->status->allowedNext(), true)) {
            throw new BusinessException(
                "Không thể chuyển đơn hàng từ {$order->status->value} sang {$toStatus->value}.",
                'order.invalid_transition',
            );
        }

        if ($toStatus === OrderStatus::SHIPPING && $order->fulfilment_type !== FulfilmentType::DELIVERY) {
            throw new BusinessException(
                'Chỉ đơn giao hàng mới chuyển sang trạng thái Đang giao hàng.',
                'order.shipping_requires_delivery',
            );
        }

        if ($toStatus !== OrderStatus::CANCELLED && $this->requiresPaidBeforeFulfilment($order) && $order->payment_status !== OrderPaymentStatus::PAID) {
            throw new BusinessException(
                'Đơn hàng thanh toán qua ví điện tử phải được thanh toán thành công trước khi xác nhận/xử lý.',
                'order.gateway_payment_required',
            );
        }
    }

    public function shouldIssueInventoryOnTransition(Order $order, OrderStatus $toStatus): bool
    {
        return in_array($toStatus, [OrderStatus::SHIPPING, OrderStatus::DELIVERED, OrderStatus::COMPLETED], true);
    }

    private function requiresPaidBeforeFulfilment(Order $order): bool
    {
        return in_array($order->payment_method_code, ['MOMO', 'ZALOPAY'], true);
    }
}
