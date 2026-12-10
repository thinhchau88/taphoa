<?php

declare(strict_types=1);

namespace App\Modules\Order\Enums;

enum OrderChannel: string
{
    case ONLINE = 'ONLINE';
    case POS = 'POS';

    public function label(): string
    {
        return match ($this) {
            self::ONLINE => 'Trực tuyến (Online)',
            self::POS => 'Tại quầy (POS)',
        };
    }
}
