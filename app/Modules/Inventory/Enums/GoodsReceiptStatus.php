<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Enums;

enum GoodsReceiptStatus: string
{
    case DRAFT = 'DRAFT';
    case POSTED = 'POSTED';
    case CANCELLED = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Nháp',
            self::POSTED => 'Đã ghi sổ',
            self::CANCELLED => 'Đã hủy',
        };
    }
}
