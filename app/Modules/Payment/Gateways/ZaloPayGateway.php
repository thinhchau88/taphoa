<?php

declare(strict_types=1);

namespace App\Modules\Payment\Gateways;

use App\Modules\Payment\Contracts\PaymentGateway;
use App\Modules\Payment\Contracts\SignatureVerifier;
use App\Modules\Payment\DTOs\GatewayCallbackPayload;
use App\Modules\Payment\DTOs\GatewayCreateResult;
use App\Shared\Exceptions\BusinessException;

final class ZaloPayGateway implements PaymentGateway
{
    public function __construct(
        private readonly SignatureVerifier $verifier,
    ) {}

    public function code(): string
    {
        return 'ZALOPAY';
    }

    public function createPayment(
        string $merchantRef,
        int $amount,
        string $orderCode,
        string $returnUrl,
        string $ipnUrl,
    ): GatewayCreateResult {
        $appId = (string) config('services.zalopay.app_id', '');
        $key1 = (string) config('services.zalopay.key1', '');
        $endpoint = (string) config('services.zalopay.endpoint', '');

        if ($appId === '' || $key1 === '' || $endpoint === '') {
            throw new BusinessException(
                'Cổng thanh toán ZaloPay chưa được cấu hình thông số kết nối.',
                'payment.gateway_not_configured',
            );
        }

        $requestPayload = [
            'app_id' => $appId,
            'app_trans_id' => $merchantRef,
            'amount' => $amount,
            'description' => "Thanh toan don hang {$orderCode}",
            'redirect_url' => $returnUrl,
            'callback_url' => $ipnUrl,
        ];

        return new GatewayCreateResult(
            merchantRef: $merchantRef,
            payUrl: $endpoint.'?app_trans_id='.urlencode($merchantRef),
            gatewayTransId: null,
            requestPayload: $requestPayload,
            responsePayload: ['configured' => true],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function verifyCallback(array $payload, string $signature): bool
    {
        $secret = (string) config('services.zalopay.key2', '');

        return $this->verifier->verify($payload, $signature, $secret);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function parseCallback(array $payload, string $signature): GatewayCallbackPayload
    {
        $returnCode = isset($payload['return_code']) ? (int) $payload['return_code'] : -1;

        return new GatewayCallbackPayload(
            merchantRef: (string) ($payload['app_trans_id'] ?? $payload['merchant_ref'] ?? ''),
            gatewayTransId: isset($payload['zp_trans_id']) ? (string) $payload['zp_trans_id'] : null,
            amount: (string) ($payload['amount'] ?? '0'),
            succeeded: $returnCode === 1,
            signature: $signature,
            rawPayload: $payload,
            message: isset($payload['return_message']) ? (string) $payload['return_message'] : null,
        );
    }
}
