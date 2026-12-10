<?php

declare(strict_types=1);

namespace App\Modules\Credit\Enums;

enum CustomerDebtStatus: string
{
    case OPEN = 'OPEN';
    case SETTLED = 'SETTLED';
    case WRITTEN_OFF = 'WRITTEN_OFF';

    public function label(): string
    {
        return match ($this) {
            self::OPEN => 'Còn nợ',
            self::SETTLED => 'Đã tất toán',
            self::WRITTEN_OFF => 'Đã xóa nợ',
        };
    }
}
