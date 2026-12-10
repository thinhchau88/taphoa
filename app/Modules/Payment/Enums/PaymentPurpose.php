<?php

declare(strict_types=1);

namespace App\Modules\Payment\Enums;

enum PaymentPurpose: string
{
    case ORDER_PAYMENT = 'ORDER_PAYMENT';
    case DEBT_REPAYMENT = 'DEBT_REPAYMENT';
    case REFUND = 'REFUND';

    public function label(): string
    {
        return match ($this) {
            self::ORDER_PAYMENT => 'Thanh toán đơn hàng',
            self::DEBT_REPAYMENT => 'Thu nợ khách hàng',
            self::REFUND => 'Hoàn tiền',
        };
    }
}
