<?php

declare(strict_types=1);

namespace App\Modules\Product\Enums;

enum ProductType: string
{
    case SIMPLE = 'SIMPLE';
    case VARIABLE = 'VARIABLE';

    public function label(): string
    {
        return match ($this) {
            self::SIMPLE => 'Sản phẩm đơn giản',
            self::VARIABLE => 'Sản phẩm có biến thể',
        };
    }
}
