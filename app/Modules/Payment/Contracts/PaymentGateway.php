<?php

declare(strict_types=1);

namespace App\Modules\Payment\Contracts;

use App\Modules\Payment\DTOs\GatewayCallbackPayload;
use App\Modules\Payment\DTOs\GatewayCreateResult;

interface PaymentGateway
{
    public function code(): string;

    public function createPayment(
        string $merchantRef,
        int $amount,
        string $orderCode,
        string $returnUrl,
        string $ipnUrl,
    ): GatewayCreateResult;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function verifyCallback(array $payload, string $signature): bool;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function parseCallback(array $payload, string $signature): GatewayCallbackPayload;
}
