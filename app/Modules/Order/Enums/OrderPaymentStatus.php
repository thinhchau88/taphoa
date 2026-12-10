<?php

declare(strict_types=1);

namespace App\Modules\Order\Enums;

enum OrderPaymentStatus: string
{
    case UNPAID = 'UNPAID';
    case PARTIALLY_PAID = 'PARTIALLY_PAID';
    case PAID = 'PAID';
    case FAILED = 'FAILED';
    case REFUNDED = 'REFUNDED';
    case PARTIALLY_REFUNDED = 'PARTIALLY_REFUNDED';

    public function label(): string
    {
        return match ($this) {
            self::UNPAID => 'Chưa thanh toán',
            self::PARTIALLY_PAID => 'Thanh toán một phần',
            self::PAID => 'Đã thanh toán',
            self::FAILED => 'Thanh toán thất bại',
            self::REFUNDED => 'Đã hoàn tiền',
            self::PARTIALLY_REFUNDED => 'Hoàn tiền một phần',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::UNPAID => 'warning',
            self::PARTIALLY_PAID, self::PARTIALLY_REFUNDED => 'info',
            self::PAID => 'success',
            self::FAILED => 'danger',
            self::REFUNDED => 'secondary',
        };
    }
}
