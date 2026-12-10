<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Enums;

enum BatchStatus: string
{
    case ACTIVE = 'ACTIVE';
    case BLOCKED = 'BLOCKED';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Hoạt động',
            self::BLOCKED => 'Đã khóa',
        };
    }
}
