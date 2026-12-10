<?php

declare(strict_types=1);

namespace App\Modules\Payment\Enums;

enum PaymentMethodCode: string
{
    case CASH = 'CASH';
    case COD = 'COD';
    case BANK_TRANSFER = 'BANK_TRANSFER';
    case MOMO = 'MOMO';
    case ZALOPAY = 'ZALOPAY';
    case CREDIT = 'CREDIT';

    public function label(): string
    {
        return match ($this) {
            self::CASH => 'Tiền mặt',
            self::COD => 'Thu hộ (COD)',
            self::BANK_TRANSFER => 'Chuyển khoản',
            self::MOMO => 'Ví MoMo',
            self::ZALOPAY => 'ZaloPay',
            self::CREDIT => 'Ghi nợ',
        };
    }

    public function isGateway(): bool
    {
        return $this === self::MOMO || $this === self::ZALOPAY;
    }
}
