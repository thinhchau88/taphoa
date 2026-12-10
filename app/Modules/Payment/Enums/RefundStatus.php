<?php

declare(strict_types=1);

namespace App\Modules\Payment\Enums;

enum RefundStatus: string
{
    case PENDING = 'PENDING';
    case COMPLETED = 'COMPLETED';
    case CANCELLED = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Chờ hoàn tiền',
            self::COMPLETED => 'Đã hoàn tiền',
            self::CANCELLED => 'Đã hủy',
        };
    }
}
