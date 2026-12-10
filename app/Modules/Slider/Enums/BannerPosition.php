<?php

declare(strict_types=1);

namespace App\Modules\Slider\Enums;

enum BannerPosition: string
{
    case HOME_TILE = 'HOME_TILE';
    case HOME_WIDE = 'HOME_WIDE';

    public function label(): string
    {
        return match ($this) {
            self::HOME_TILE => 'Ô banner trang chủ (hàng 3 ô)',
            self::HOME_WIDE => 'Banner rộng trang chủ',
        };
    }
}
