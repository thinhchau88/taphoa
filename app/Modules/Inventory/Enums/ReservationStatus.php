<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Enums;

enum ReservationStatus: string
{
    case ACTIVE = 'ACTIVE';
    case CONSUMED = 'CONSUMED';
    case RELEASED = 'RELEASED';
}
