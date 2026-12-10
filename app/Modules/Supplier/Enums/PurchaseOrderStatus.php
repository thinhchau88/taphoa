<?php

declare(strict_types=1);

namespace App\Modules\Supplier\Enums;

enum PurchaseOrderStatus: string
{
    case DRAFT = 'DRAFT';
    case ORDERED = 'ORDERED';
    case PARTIALLY_RECEIVED = 'PARTIALLY_RECEIVED';
    case RECEIVED = 'RECEIVED';
    case CANCELLED = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Nháp',
            self::ORDERED => 'Đã đặt hàng',
            self::PARTIALLY_RECEIVED => 'Nhập một phần',
            self::RECEIVED => 'Đã nhập đủ',
            self::CANCELLED => 'Đã hủy',
        };
    }
}
