<?php

declare(strict_types=1);

namespace App\Modules\Product\Enums;

enum ProductStatus: string
{
    case DRAFT = 'DRAFT';
    case ACTIVE = 'ACTIVE';
    case INACTIVE = 'INACTIVE';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Nháp',
            self::ACTIVE => 'Đang bán',
            self::INACTIVE => 'Ngừng bán',
        };
    }
}
