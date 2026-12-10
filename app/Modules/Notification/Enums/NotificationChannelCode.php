<?php

declare(strict_types=1);

namespace App\Modules\Notification\Enums;

enum NotificationChannelCode: string
{
    case EMAIL = 'EMAIL';
    case ZALO = 'ZALO';
}
