<?php

declare(strict_types=1);

namespace App\Modules\Payment\Enums;

enum PaymentStatus: string
{
    case PENDING = 'PENDING';
    case SUCCEEDED = 'SUCCEEDED';
    case FAILED = 'FAILED';
    case CANCELLED = 'CANCELLED';
    case EXPIRED = 'EXPIRED';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Đang chờ',
            self::SUCCEEDED => 'Thành công',
            self::FAILED => 'Thất bại',
            self::CANCELLED => 'Đã hủy',
            self::EXPIRED => 'Hết hạn',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::PENDING => 'warning',
            self::SUCCEEDED => 'success',
            self::FAILED => 'danger',
            self::CANCELLED, self::EXPIRED => 'secondary',
        };
    }
}
