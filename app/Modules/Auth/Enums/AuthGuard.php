<?php

declare(strict_types=1);

namespace App\Modules\Auth\Enums;

enum AuthGuard: string
{
    case CUSTOMER = 'CUSTOMER';
    case ADMIN = 'ADMIN';
}
