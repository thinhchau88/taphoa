<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Enums;

enum PromotionScope: string
{
    case ORDER = 'ORDER';
    case PRODUCT = 'PRODUCT';
    case CATEGORY = 'CATEGORY';

    public function label(): string
    {
        return match ($this) {
            self::ORDER => 'Toàn đơn hàng',
            self::PRODUCT => 'Sản phẩm chỉ định',
            self::CATEGORY => 'Danh mục chỉ định',
        };
    }
}
