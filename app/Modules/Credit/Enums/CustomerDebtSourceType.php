<?php

declare(strict_types=1);

namespace App\Modules\Credit\Enums;

enum CustomerDebtSourceType: string
{
    case ORDER = 'ORDER';
    case OPENING_BALANCE = 'OPENING_BALANCE';
    case ADJUSTMENT = 'ADJUSTMENT';
}
