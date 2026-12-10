<?php

declare(strict_types=1);

namespace App\Modules\Notification\Enums;

enum NotificationStatus: string
{
    case PENDING = 'PENDING';
    case SENT = 'SENT';
    case FAILED = 'FAILED';
    /** Credentials, template or recipient missing: nothing was sent, and nothing pretends it was. */
    case SKIPPED = 'SKIPPED';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Đang chờ gửi',
            self::SENT => 'Đã gửi',
            self::FAILED => 'Thất bại',
            self::SKIPPED => 'Bỏ qua (chưa cấu hình)',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::PENDING => 'warning',
            self::SENT => 'success',
            self::FAILED => 'danger',
            self::SKIPPED => 'secondary',
        };
    }
}
