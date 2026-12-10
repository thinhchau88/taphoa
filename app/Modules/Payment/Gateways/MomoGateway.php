<?php

declare(strict_types=1);

namespace App\Modules\Payment\Gateways;

use App\Modules\Payment\Contracts\PaymentGateway;
use App\Modules\Payment\DTOs\GatewayCallbackPayload;
use App\Modules\Payment\DTOs\GatewayCallbackResult;
use App\Modules\Payment\DTOs\GatewayCreateResult;
use App\Modules\Payment\DTOs\GatewayHttpResponse;
use App\Modules\Payment\DTOs\GatewayQueryResult;
use App\Modules\Payment\Enums\GatewayCallbackStatus;
use App\Modules\Payment\Enums\GatewayOutcome;
use App\Shared\Exceptions\BusinessException;
use Illuminate\Support\Facades\Log;

/**
 * MoMo "payment gateway" API v2 (captureWallet). Scheme and field order: docs/momo-integration.md.
 * Every request and callback is signed with HMAC-SHA256 over alphabetically ordered key=value pairs.
 */
final class MomoGateway implements PaymentGateway
{
    /** Fields of the IPN signature, in the order MoMo signs them. */
    private const IPN_FIELDS = [
        'accessKey', 'amount', 'extraData', 'message', 'orderId', 'orderInfo', 'orderType',
        'partnerCode', 'payType', 'requestId', 'responseTime', 'resultCode', 'transId',
    ];

    public function code(): string
    {
        return 'MOMO';
    }

    public function isConfigured(): bool
    {
        return $this->cfg('partner_code') !== '' && $this->cfg('access_key') !== ''
            && $this->cfg('secret_key') !== '' && $this->cfg('endpoint') !== '';
    }

    public function createPayment(
        string $merchantRef,
        int $amount,
        string $orderCode,
        string $returnUrl,
        string $ipnUrl,
    ): GatewayCreateResult {
        $this->assertConfigured();

        $body = [
            'partnerCode' => $this->cfg('partner_code'),
            'requestId' => $merchantRef,
            'amount' => $amount,
            'orderId' => $merchantRef,
            'orderInfo' => "Thanh toan don hang {$orderCode}",
            'redirectUrl' => $returnUrl,
            'ipnUrl' => $ipnUrl,
            'lang' => 'vi',
            'extraData' => '',
            'requestType' => $this->cfg('request_type') ?: 'captureWallet',
        ];
        $body['accessKey'] = $this->cfg('access_key');
        $body['signature'] = $this->sign($this->raw($body, [
            'accessKey', 'amount', 'extraData', 'ipnUrl', 'orderId', 'orderInfo',
            'partnerCode', 'redirectUrl', 'requestId', 'requestType',
        ]));

        $response = GatewaySupport::json('MoMo', 'create', fn () => GatewaySupport::client((int) config('services.momo.timeout', 30))
            ->asJson()->post($this->url('/v2/gateway/api/create'), $body));

        $resultCode = (int) ($response['resultCode'] ?? -1);
        $payUrl = (string) ($response['payUrl'] ?? '');
        if ($resultCode !== 0 || $payUrl === '') {
            Log::channel('payments')->warning('MoMo create rejected', ['merchant_ref' => $merchantRef, 'result_code' => $resultCode, 'message' => (string) ($response['message'] ?? '')]);

            throw new BusinessException('MoMo không thể khởi tạo giao dịch lúc này. Vui lòng thử lại hoặc chọn phương thức khác.', 'payment.gateway_rejected');
        }

        return new GatewayCreateResult(
            merchantRef: $merchantRef,
            payUrl: $payUrl,
            gatewayTransId: null,
            requestPayload: GatewaySupport::withoutSecrets($body, ['accessKey', 'signature']),
            responsePayload: GatewaySupport::withoutSecrets($response, ['signature']),
        );
    }

    public function verifyCallback(array $payload): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        $given = (string) ($payload['signature'] ?? '');
        $data = $payload;
        $data['accessKey'] = $this->cfg('access_key');

        return GatewaySupport::signaturesMatch($this->sign($this->raw($data, self::IPN_FIELDS)), $given);
    }

    public function parseCallback(array $payload): GatewayCallbackPayload
    {
        $code = isset($payload['resultCode']) ? (int) $payload['resultCode'] : -1;

        return new GatewayCallbackPayload(
            merchantRef: (string) ($payload['orderId'] ?? ''),
            gatewayTransId: isset($payload['transId']) ? (string) $payload['transId'] : null,
            amount: (string) ($payload['amount'] ?? '0'),
            outcome: $this->outcomeFor($code),
            rawPayload: $payload,
            message: isset($payload['message']) ? (string) $payload['message'] : null,
        );
    }

    public function queryTransaction(string $merchantRef): GatewayQueryResult
    {
        $this->assertConfigured();

        $body = [
            'partnerCode' => $this->cfg('partner_code'),
            'requestId' => 'Q'.bin2hex(random_bytes(8)),
            'orderId' => $merchantRef,
            'lang' => 'vi',
        ];
        $withKey = $body + ['accessKey' => $this->cfg('access_key')];
        $body['signature'] = $this->sign($this->raw($withKey, ['accessKey', 'orderId', 'partnerCode', 'requestId']));

        $response = GatewaySupport::json('MoMo', 'query', fn () => GatewaySupport::client((int) config('services.momo.timeout', 30))
            ->asJson()->post($this->url('/v2/gateway/api/query'), $body));

        $code = isset($response['resultCode']) ? (int) $response['resultCode'] : -1;

        return new GatewayQueryResult(
            outcome: $this->outcomeFor($code),
            amount: isset($response['amount']) ? (string) $response['amount'] : null,
            gatewayTransId: isset($response['transId']) ? (string) $response['transId'] : null,
            rawResponse: GatewaySupport::withoutSecrets($response, ['signature']),
            message: isset($response['message']) ? (string) $response['message'] : null,
        );
    }

    public function callbackResponse(?GatewayCallbackResult $result): GatewayHttpResponse
    {
        if ($result === null) {
            return new GatewayHttpResponse(500, ['message' => 'error']);
        }

        // MoMo expects HTTP 204 for a callback that was received and understood.
        return match ($result->status) {
            GatewayCallbackStatus::REJECTED => new GatewayHttpResponse(400, ['message' => 'rejected']),
            default => new GatewayHttpResponse(204),
        };
    }

    /**
     * IPN and query result codes. Only 0 is a payment. Codes meaning "still in progress" must never
     * fail a payment, and unknown codes are treated as not final (UNVERIFIED table, see docs).
     */
    private function outcomeFor(int $code): GatewayOutcome
    {
        return match (true) {
            $code === 0 => GatewayOutcome::SUCCESS,
            $code === 1005 => GatewayOutcome::EXPIRED,
            in_array($code, [1001, 1002, 1003, 1004, 1006], true) => GatewayOutcome::FAILURE,
            default => GatewayOutcome::PENDING,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $fields
     */
    private function raw(array $data, array $fields): string
    {
        $pairs = [];
        foreach ($fields as $field) {
            $value = $data[$field] ?? '';
            $pairs[] = $field.'='.(is_bool($value) ? ($value ? '1' : '0') : (string) $value);
        }

        return implode('&', $pairs);
    }

    private function sign(string $raw): string
    {
        return GatewaySupport::hmacSha256($raw, $this->cfg('secret_key'));
    }

    private function url(string $path): string
    {
        return rtrim($this->cfg('endpoint'), '/').$path;
    }

    private function cfg(string $key): string
    {
        return trim((string) config("services.momo.{$key}", ''));
    }

    private function assertConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new BusinessException('Cổng thanh toán MoMo chưa được cấu hình thông số kết nối.', 'payment.gateway_not_configured');
        }
    }
}
