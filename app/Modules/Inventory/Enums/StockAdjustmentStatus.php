<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Enums;

enum StockAdjustmentStatus: string
{
    case DRAFT = 'DRAFT';
    case POSTED = 'POSTED';
    case CANCELLED = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Chờ duyệt',
            self::POSTED => 'Đã xác nhận',
            self::CANCELLED => 'Đã hủy',
        };
    }
}
