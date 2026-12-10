<?php

declare(strict_types=1);

namespace App\Modules\Payment\Contracts;

use App\Modules\Payment\DTOs\GatewayCallbackResult;
use App\Modules\Payment\DTOs\GatewayQueryResult;

interface GatewayCallbackHandler
{
    /**
     * Process a provider callback (signature verification, idempotency, settlement).
     *
     * @param  array<string, mixed>  $payload
     */
    public function handle(string $gatewayCode, array $payload): GatewayCallbackResult;

    /**
     * Settle a transaction from a status-query answer with exactly the same rules as a callback.
     * Non-final answers (PENDING) change nothing.
     */
    public function applyQueryResult(string $gatewayCode, string $merchantRef, GatewayQueryResult $result): GatewayCallbackResult;
}
