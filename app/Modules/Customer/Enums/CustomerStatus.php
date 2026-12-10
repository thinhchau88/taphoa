<?php

declare(strict_types=1);

namespace App\Modules\Customer\Enums;

enum CustomerStatus: string
{
    case ACTIVE = 'ACTIVE';
    case LOCKED = 'LOCKED';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Hoạt động',
            self::LOCKED => 'Đã khóa',
        };
    }
}
