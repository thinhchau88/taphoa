<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Enums;

enum InventoryTransactionType: string
{
    case RECEIPT = 'RECEIPT';
    case RESERVE = 'RESERVE';
    case RELEASE = 'RELEASE';
    case SALE_ISSUE = 'SALE_ISSUE';
    case RETURN_IN = 'RETURN_IN';
    case CONVERT_OUT = 'CONVERT_OUT';
    case CONVERT_IN = 'CONVERT_IN';
    case ADJUST_IN = 'ADJUST_IN';
    case ADJUST_OUT = 'ADJUST_OUT';
    case WRITE_OFF = 'WRITE_OFF';

    public function category(): string
    {
        return match ($this) {
            self::RECEIPT => 'IN',
            self::SALE_ISSUE => 'OUT',
            self::RESERVE => 'RESERVATION',
            self::RELEASE => 'RELEASE',
            self::RETURN_IN => 'RETURN',
            self::CONVERT_OUT, self::CONVERT_IN => 'CONVERSION',
            self::ADJUST_IN, self::ADJUST_OUT, self::WRITE_OFF => 'ADJUSTMENT',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::RECEIPT => 'Nhập kho (IN)',
            self::RESERVE => 'Giữ hàng (RESERVATION)',
            self::RELEASE => 'Nhả giữ hàng (RELEASE)',
            self::SALE_ISSUE => 'Xuất kho (OUT)',
            self::RETURN_IN => 'Nhập trả hàng (RETURN)',
            self::CONVERT_OUT => 'Xuất chuyển đổi đơn vị',
            self::CONVERT_IN => 'Nhập chuyển đổi đơn vị',
            self::ADJUST_IN => 'Điều chỉnh tăng (ADJUSTMENT)',
            self::ADJUST_OUT => 'Điều chỉnh giảm (ADJUSTMENT)',
            self::WRITE_OFF => 'Xuất hủy (ADJUSTMENT)',
        };
    }
}
