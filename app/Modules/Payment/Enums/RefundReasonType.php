<?php

declare(strict_types=1);

namespace App\Modules\Payment\Enums;

enum RefundReasonType: string
{
    case CANCELLATION = 'CANCELLATION';
    case RETURN = 'RETURN';
    case OVERPAYMENT = 'OVERPAYMENT';
}
