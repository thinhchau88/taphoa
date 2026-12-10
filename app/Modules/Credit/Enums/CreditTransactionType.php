<?php

declare(strict_types=1);

namespace App\Modules\Credit\Enums;

enum CreditTransactionType: string
{
    case DEBIT = 'DEBIT';
    case CREDIT = 'CREDIT';
    case ADJUSTMENT = 'ADJUSTMENT';
    case REVERSAL = 'REVERSAL';
    case WRITE_OFF = 'WRITE_OFF';

    public function label(): string
    {
        return match ($this) {
            self::DEBIT => 'Ghi nợ đơn hàng',
            self::CREDIT => 'Thu nợ',
            self::ADJUSTMENT => 'Điều chỉnh công nợ',
            self::REVERSAL => 'Đảo bút toán',
            self::WRITE_OFF => 'Xóa nợ khó đòi',
        };
    }
}
