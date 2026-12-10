<?php

declare(strict_types=1);

namespace App\Modules\Payment\Enums;

enum BankTransactionStatus: string
{
    case UNMATCHED = 'UNMATCHED';
    case SUGGESTED = 'SUGGESTED';
    case CONFIRMED = 'CONFIRMED';
    case REJECTED = 'REJECTED';

    public function label(): string
    {
        return match ($this) {
            self::UNMATCHED => 'Chưa khớp',
            self::SUGGESTED => 'Gợi ý khớp',
            self::CONFIRMED => 'Đã xác nhận',
            self::REJECTED => 'Đã từ chối',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::UNMATCHED => 'warning',
            self::SUGGESTED => 'info',
            self::CONFIRMED => 'success',
            self::REJECTED => 'secondary',
        };
    }

    public function isOpen(): bool
    {
        return $this === self::UNMATCHED || $this === self::SUGGESTED;
    }
}
