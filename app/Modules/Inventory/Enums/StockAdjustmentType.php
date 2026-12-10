<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Enums;

enum StockAdjustmentType: string
{
    case STOCK_TAKE = 'STOCK_TAKE';
    case DAMAGE = 'DAMAGE';
    case EXPIRY_WRITE_OFF = 'EXPIRY_WRITE_OFF';
    case CORRECTION = 'CORRECTION';
    case OTHER = 'OTHER';

    public function label(): string
    {
        return match ($this) {
            self::STOCK_TAKE => 'Kiểm kê kho',
            self::DAMAGE => 'Hư hỏng',
            self::EXPIRY_WRITE_OFF => 'Hủy hết hạn',
            self::CORRECTION => 'Điều chỉnh sai lệch',
            self::OTHER => 'Khác',
        };
    }
}
