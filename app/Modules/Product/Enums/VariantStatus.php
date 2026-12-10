<?php

declare(strict_types=1);

namespace App\Modules\Product\Enums;

enum VariantStatus: string
{
    case ACTIVE = 'ACTIVE';
    case INACTIVE = 'INACTIVE';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Đang bán',
            self::INACTIVE => 'Ngừng bán',
        };
    }
}
