<?php

declare(strict_types=1);

namespace App\Modules\Payment\Gateways;

use App\Modules\Payment\Contracts\PaymentGateway;
use App\Modules\Payment\Contracts\SignatureVerifier;
use App\Modules\Payment\DTOs\GatewayCallbackPayload;
use App\Modules\Payment\DTOs\GatewayCreateResult;
use App\Shared\Exceptions\BusinessException;

final class MomoGateway implements PaymentGateway
{
    public function __construct(
        private readonly SignatureVerifier $verifier,
    ) {}

    public function code(): string
    {
        return 'MOMO';
    }

    public function createPayment(
        string $merchantRef,
        int $amount,
        string $orderCode,
        string $returnUrl,
        string $ipnUrl,
    ): GatewayCreateResult {
        $partnerCode = (string) config('services.momo.partner_code', '');
        $secretKey = (string) config('services.momo.secret_key', '');
        $endpoint = (string) config('services.momo.endpoint', '');

        if ($partnerCode === '' || $secretKey === '' || $endpoint === '') {
            throw new BusinessException(
                'Cổng thanh toán MoMo chưa được cấu hình thông số kết nối.',
                'payment.gateway_not_configured',
            );
        }

        $requestPayload = [
            'partnerCode' => $partnerCode,
            'orderId' => $merchantRef,
            'requestId' => $merchantRef,
            'amount' => $amount,
            'orderInfo' => "Thanh toan don hang {$orderCode}",
            'redirectUrl' => $returnUrl,
            'ipnUrl' => $ipnUrl,
        ];

        return new GatewayCreateResult(
            merchantRef: $merchantRef,
            payUrl: $endpoint.'?orderId='.urlencode($merchantRef),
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
        $secret = (string) config('services.momo.secret_key', '');

        return $this->verifier->verify($payload, $signature, $secret);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function parseCallback(array $payload, string $signature): GatewayCallbackPayload
    {
        $resultCode = isset($payload['resultCode']) ? (int) $payload['resultCode'] : -1;

        return new GatewayCallbackPayload(
            merchantRef: (string) ($payload['orderId'] ?? $payload['merchant_ref'] ?? ''),
            gatewayTransId: isset($payload['transId']) ? (string) $payload['transId'] : null,
            amount: (string) ($payload['amount'] ?? '0'),
            succeeded: $resultCode === 0,
            signature: $signature,
            rawPayload: $payload,
            message: isset($payload['message']) ? (string) $payload['message'] : null,
        );
    }
}
