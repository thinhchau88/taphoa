<?php

declare(strict_types=1);

namespace App\Modules\Notification\Enums;

enum NotificationType: string
{
    case ORDER_PLACED = 'ORDER_PLACED';
    case ORDER_PAID = 'ORDER_PAID';
    case ORDER_STATUS = 'ORDER_STATUS';
    case ORDER_CANCELLED = 'ORDER_CANCELLED';
    case PAYMENT_CONFIRMED = 'PAYMENT_CONFIRMED';
    case PAYMENT_FAILED = 'PAYMENT_FAILED';
    case REFUND_REQUIRED = 'REFUND_REQUIRED';
    case DEBT_REPAYMENT = 'DEBT_REPAYMENT';
    case STOCK_ALERT = 'STOCK_ALERT';

    public function label(): string
    {
        return match ($this) {
            self::ORDER_PLACED => 'Đơn hàng mới',
            self::ORDER_PAID => 'Đơn hàng đã thanh toán',
            self::ORDER_STATUS => 'Cập nhật trạng thái đơn',
            self::ORDER_CANCELLED => 'Đơn hàng bị hủy',
            self::PAYMENT_CONFIRMED => 'Xác nhận thanh toán',
            self::PAYMENT_FAILED => 'Thanh toán thất bại',
            self::REFUND_REQUIRED => 'Cần hoàn tiền',
            self::DEBT_REPAYMENT => 'Biên nhận thu nợ',
            self::STOCK_ALERT => 'Cảnh báo tồn kho & hạn dùng',
        };
    }

    /** Blade view under resources/views/emails. */
    public function emailView(): string
    {
        return 'emails.'.strtolower(str_replace('_', '-', $this->value));
    }

    /** Settings key holding the approved ZNS template id for this type, or null when Zalo is not used. */
    public function zaloTemplateSetting(): ?string
    {
        return match ($this) {
            self::ORDER_PAID => 'notification.zalo_template_order_paid',
            self::ORDER_STATUS, self::ORDER_CANCELLED => 'notification.zalo_template_order_status',
            self::PAYMENT_CONFIRMED => 'notification.zalo_template_payment',
            default => null,
        };
    }

    /** Key into config('notification.zalo.params'). */
    public function zaloParamsKey(): string
    {
        return match ($this) {
            self::ORDER_PAID => 'order_paid',
            self::ORDER_STATUS, self::ORDER_CANCELLED => 'order_status',
            default => 'payment',
        };
    }
}
