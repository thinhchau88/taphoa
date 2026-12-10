<?php

declare(strict_types=1);

namespace App\Modules\Payment\Contracts;

use App\Modules\Payment\DTOs\GatewayCallbackPayload;
use App\Modules\Payment\DTOs\GatewayCallbackResult;
use App\Modules\Payment\DTOs\GatewayCreateResult;
use App\Modules\Payment\DTOs\GatewayHttpResponse;
use App\Modules\Payment\DTOs\GatewayQueryResult;
use App\Shared\Exceptions\BusinessException;

/**
 * One online payment provider. All provider-specific details (signature scheme, field names,
 * response format) stay inside the implementation.
 */
interface PaymentGateway
{
    public function code(): string;

    /** True when every credential the provider needs is present in the environment. */
    public function isConfigured(): bool;

    /**
     * Ask the provider to open a payment. Never retried automatically (a retry could create a
     * second payable order). The returned merchantRef is the reference the provider knows; it may
     * differ from the proposed one when the provider imposes its own format.
     *
     * @throws BusinessException when unconfigured or the provider cannot be reached
     */
    public function createPayment(
        string $merchantRef,
        int $amount,
        string $orderCode,
        string $returnUrl,
        string $ipnUrl,
    ): GatewayCreateResult;

    /**
     * Authenticity of a server-to-server callback body, using the provider's own scheme.
     *
     * @param  array<string, mixed>  $payload
     */
    public function verifyCallback(array $payload): bool;

    /**
     * Extract reference, amount and outcome. Only call this on a payload that is being logged;
     * trust it only after verifyCallback() returned true.
     *
     * @param  array<string, mixed>  $payload
     */
    public function parseCallback(array $payload): GatewayCallbackPayload;

    /**
     * Ask the provider for the status of one transaction (used when no callback arrived).
     *
     * @throws BusinessException when unconfigured or the provider cannot be reached
     */
    public function queryTransaction(string $merchantRef): GatewayQueryResult;

    /**
     * The HTTP answer the provider expects. $result is null when processing failed unexpectedly
     * and the provider should retry.
     */
    public function callbackResponse(?GatewayCallbackResult $result): GatewayHttpResponse;
}
