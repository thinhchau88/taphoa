<?php

declare(strict_types=1);

namespace App\Modules\Order\Enums;

enum OrderStatus: string
{
    case PENDING = 'PENDING';
    case CONFIRMED = 'CONFIRMED';
    case PROCESSING = 'PROCESSING';
    case SHIPPING = 'SHIPPING';
    case DELIVERED = 'DELIVERED';
    case COMPLETED = 'COMPLETED';
    case CANCELLED = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Chờ xác nhận',
            self::CONFIRMED => 'Đã xác nhận',
            self::PROCESSING => 'Đang xử lý',
            self::SHIPPING => 'Đang giao hàng',
            self::DELIVERED => 'Đã giao hàng',
            self::COMPLETED => 'Hoàn tất',
            self::CANCELLED => 'Đã hủy',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::PENDING => 'warning',
            self::CONFIRMED, self::PROCESSING => 'info',
            self::SHIPPING => 'primary',
            self::DELIVERED, self::COMPLETED => 'success',
            self::CANCELLED => 'danger',
        };
    }

    public function isTerminal(): bool
    {
        return $this === self::COMPLETED || $this === self::CANCELLED;
    }

    /**
     * @return list<self>
     */
    public function allowedNext(): array
    {
        return match ($this) {
            self::PENDING => [self::CONFIRMED, self::PROCESSING, self::SHIPPING, self::DELIVERED, self::COMPLETED, self::CANCELLED],
            self::CONFIRMED => [self::PROCESSING, self::SHIPPING, self::DELIVERED, self::COMPLETED, self::CANCELLED],
            self::PROCESSING => [self::SHIPPING, self::DELIVERED, self::COMPLETED, self::CANCELLED],
            self::SHIPPING => [self::DELIVERED, self::COMPLETED, self::CANCELLED],
            self::DELIVERED => [self::COMPLETED, self::CANCELLED],
            self::COMPLETED, self::CANCELLED => [],
        };
    }
}
