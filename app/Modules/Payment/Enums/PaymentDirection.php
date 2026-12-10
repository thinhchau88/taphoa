<?php

declare(strict_types=1);

namespace App\Modules\Payment\Enums;

enum PaymentDirection: string
{
    case IN = 'IN';
    case OUT = 'OUT';
}
