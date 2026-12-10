<?php

declare(strict_types=1);

namespace App\Modules\Payment\Enums;

enum GatewayCallbackStatus: string
{
    case RECEIVED = 'RECEIVED';
    case PROCESSED = 'PROCESSED';
    case DUPLICATE = 'DUPLICATE';
    case REJECTED = 'REJECTED';
}
