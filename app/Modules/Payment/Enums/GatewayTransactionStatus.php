<?php

declare(strict_types=1);

namespace App\Modules\Payment\Enums;

enum GatewayTransactionStatus: string
{
    case PENDING = 'PENDING';
    case SUCCEEDED = 'SUCCEEDED';
    case FAILED = 'FAILED';
    case CANCELLED = 'CANCELLED';
    case EXPIRED = 'EXPIRED';
}
