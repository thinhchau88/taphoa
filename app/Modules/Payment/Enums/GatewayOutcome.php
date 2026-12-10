<?php

declare(strict_types=1);

namespace App\Modules\Payment\Enums;

/** What a provider told us about one transaction (callback or query). */
enum GatewayOutcome: string
{
    case SUCCESS = 'SUCCESS';
    case FAILURE = 'FAILURE';
    case EXPIRED = 'EXPIRED';
    /** Not final yet (processing, waiting for the customer, unknown code): never settles anything. */
    case PENDING = 'PENDING';
}
