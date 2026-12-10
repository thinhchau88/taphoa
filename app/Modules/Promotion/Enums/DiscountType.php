<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Enums;

enum DiscountType: string
{
    case PERCENT = 'PERCENT';
    case FIXED = 'FIXED';

    public function label(): string
    {
        return match ($this) {
            self::PERCENT => 'Phần trăm (%)',
            self::FIXED => 'Số tiền cố định',
        };
    }
}
