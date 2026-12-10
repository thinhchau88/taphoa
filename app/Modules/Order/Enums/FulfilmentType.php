<?php

declare(strict_types=1);

namespace App\Modules\Order\Enums;

enum FulfilmentType: string
{
    case DELIVERY = 'DELIVERY';
    case PICKUP = 'PICKUP';
    case COUNTER = 'COUNTER';

    public function label(): string
    {
        return match ($this) {
            self::DELIVERY => 'Giao hàng',
            self::PICKUP => 'Nhận tại cửa hàng',
            self::COUNTER => 'Mua tại quầy',
        };
    }
}
