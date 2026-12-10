<?php

declare(strict_types=1);

namespace App\Modules\Order\Enums;

enum OrderInventoryStatus: string
{
    case NOT_ALLOCATED = 'NOT_ALLOCATED';
    case RESERVED = 'RESERVED';
    case ISSUED = 'ISSUED';
    case RELEASED = 'RELEASED';
    case PARTIALLY_RETURNED = 'PARTIALLY_RETURNED';
    case RETURNED = 'RETURNED';

    public function label(): string
    {
        return match ($this) {
            self::NOT_ALLOCATED => 'Chưa phân bổ',
            self::RESERVED => 'Đang giữ hàng',
            self::ISSUED => 'Đã xuất kho',
            self::RELEASED => 'Đã nhả giữ hàng',
            self::PARTIALLY_RETURNED => 'Trả hàng một phần',
            self::RETURNED => 'Đã trả hàng',
        };
    }
}
