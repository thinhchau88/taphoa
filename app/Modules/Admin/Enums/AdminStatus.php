<?php

declare(strict_types=1);

namespace App\Modules\Admin\Enums;

enum AdminStatus: string
{
    case ACTIVE = 'ACTIVE';
    case DISABLED = 'DISABLED';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Hoạt động',
            self::DISABLED => 'Đã khóa',
        };
    }
}
