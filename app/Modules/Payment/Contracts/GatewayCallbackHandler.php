<?php

declare(strict_types=1);

namespace App\Modules\Payment\Contracts;

use App\Modules\Payment\DTOs\GatewayCallbackResult;

interface GatewayCallbackHandler
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(string $gatewayCode, array $payload, string $signature): GatewayCallbackResult;
}
