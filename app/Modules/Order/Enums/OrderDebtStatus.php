<?php

declare(strict_types=1);

namespace App\Modules\Order\Enums;

enum OrderDebtStatus: string
{
    case NONE = 'NONE';
    case OUTSTANDING = 'OUTSTANDING';
    case SETTLED = 'SETTLED';
    case WRITTEN_OFF = 'WRITTEN_OFF';

    public function label(): string
    {
        return match ($this) {
            self::NONE => 'Không ghi nợ',
            self::OUTSTANDING => 'Còn nợ',
            self::SETTLED => 'Đã tất toán',
            self::WRITTEN_OFF => 'Đã xóa nợ',
        };
    }
}
