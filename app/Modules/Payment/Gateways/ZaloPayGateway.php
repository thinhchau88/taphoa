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
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * ZaloPay Gateway v2. Orders are signed with key1, callbacks are verified with key2.
 * Scheme details and sources: docs/zalopay-integration.md.
 */
final class ZaloPayGateway implements PaymentGateway
{
    public function code(): string
    {
        return 'ZALOPAY';
    }

    public function isConfigured(): bool
    {
        return $this->cfg('app_id') !== '' && $this->cfg('key1') !== ''
            && $this->cfg('key2') !== '' && $this->cfg('endpoint') !== '';
    }

    public function createPayment(
        string $merchantRef,
        int $amount,
        string $orderCode,
        string $returnUrl,
        string $ipnUrl,
    ): GatewayCreateResult {
        $this->assertConfigured();

        // ZaloPay requires app_trans_id = yymmdd_<unique>, the date in GMT+7.
        $appTransId = CarbonImmutable::now('Asia/Ho_Chi_Minh')->format('ymd').'_'.substr((string) preg_replace('/[^A-Za-z0-9]/', '', $merchantRef), 0, 32);
        $appTime = (int) round(microtime(true) * 1000);

        $body = [
            'app_id' => $this->cfg('app_id'),
            'app_user' => $orderCode,
            'app_time' => $appTime,
            'amount' => $amount,
            'app_trans_id' => $appTransId,
            'embed_data' => json_encode(['redirecturl' => $returnUrl], JSON_UNESCAPED_SLASHES) ?: '{}',
            'item' => '[]',
            'description' => "Thanh toan don hang {$orderCode}",
            'bank_code' => '',
            'callback_url' => $ipnUrl,
        ];
        $body['mac'] = GatewaySupport::hmacSha256(
            implode('|', [$body['app_id'], $body['app_trans_id'], $body['app_user'], $body['amount'], $body['app_time'], $body['embed_data'], $body['item']]),
            $this->cfg('key1'),
        );

        $response = GatewaySupport::json('ZaloPay', 'create', fn () => GatewaySupport::client((int) config('services.zalopay.timeout', 30))
            ->asForm()->post($this->url('/v2/create'), $body));

        $returnCode = (int) ($response['return_code'] ?? -1);
        $orderUrl = (string) ($response['order_url'] ?? '');
        if ($returnCode !== 1 || $orderUrl === '') {
            Log::channel('payments')->warning('ZaloPay create rejected', [
                'merchant_ref' => $appTransId, 'return_code' => $returnCode,
                'sub_return_code' => $response['sub_return_code'] ?? null, 'message' => (string) ($response['return_message'] ?? ''),
            ]);

            throw new BusinessException('ZaloPay không thể khởi tạo giao dịch lúc này. Vui lòng thử lại hoặc chọn phương thức khác.', 'payment.gateway_rejected');
        }

        return new GatewayCreateResult(
            merchantRef: $appTransId,
            payUrl: $orderUrl,
            gatewayTransId: null,
            requestPayload: GatewaySupport::withoutSecrets($body, ['mac']),
            responsePayload: GatewaySupport::withoutSecrets($response, ['mac']),
        );
    }

    public function verifyCallback(array $payload): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        $data = $payload['data'] ?? null;
        $mac = (string) ($payload['mac'] ?? '');
        if (! is_string($data) || $data === '') {
            return false;
        }

        // The MAC covers the raw `data` string exactly as sent, so it must not be re-encoded.
        return GatewaySupport::signaturesMatch(GatewaySupport::hmacSha256($data, $this->cfg('key2')), $mac);
    }

    public function parseCallback(array $payload): GatewayCallbackPayload
    {
        $data = json_decode((string) ($payload['data'] ?? ''), true);
        $data = is_array($data) ? $data : [];

        // ZaloPay only calls back for successful payments.
        return new GatewayCallbackPayload(
            merchantRef: (string) ($data['app_trans_id'] ?? ''),
            gatewayTransId: isset($data['zp_trans_id']) ? (string) $data['zp_trans_id'] : null,
            amount: (string) ($data['amount'] ?? '0'),
            outcome: GatewayOutcome::SUCCESS,
            rawPayload: $payload,
            message: null,
        );
    }

    public function queryTransaction(string $merchantRef): GatewayQueryResult
    {
        $this->assertConfigured();

        $body = [
            'app_id' => $this->cfg('app_id'),
            'app_trans_id' => $merchantRef,
        ];
        $body['mac'] = GatewaySupport::hmacSha256($body['app_id'].'|'.$body['app_trans_id'].'|'.$this->cfg('key1'), $this->cfg('key1'));

        $response = GatewaySupport::json('ZaloPay', 'query', fn () => GatewaySupport::client((int) config('services.zalopay.timeout', 30))
            ->asForm()->post($this->url('/v2/query'), $body));

        $code = (int) ($response['return_code'] ?? 0);
        $outcome = match (true) {
            $code === 1 => GatewayOutcome::SUCCESS,
            // 2 = the order failed or was not paid and is invalid; 3 = not paid yet / processing.
            $code === 2 => GatewayOutcome::FAILURE,
            default => GatewayOutcome::PENDING,
        };

        return new GatewayQueryResult(
            outcome: $outcome,
            amount: isset($response['amount']) ? (string) $response['amount'] : null,
            gatewayTransId: isset($response['zp_trans_id']) ? (string) $response['zp_trans_id'] : null,
            rawResponse: $response,
            message: isset($response['return_message']) ? (string) $response['return_message'] : null,
        );
    }

    public function callbackResponse(?GatewayCallbackResult $result): GatewayHttpResponse
    {
        // return_code 0 makes ZaloPay retry the callback; -1 reports a rejected callback; 1 = done.
        if ($result === null) {
            return new GatewayHttpResponse(200, ['return_code' => 0, 'return_message' => 'exception']);
        }

        return match ($result->status) {
            GatewayCallbackStatus::REJECTED => new GatewayHttpResponse(200, ['return_code' => -1, 'return_message' => 'rejected']),
            default => new GatewayHttpResponse(200, ['return_code' => 1, 'return_message' => 'success']),
        };
    }

    private function url(string $path): string
    {
        return rtrim($this->cfg('endpoint'), '/').$path;
    }

    private function cfg(string $key): string
    {
        return trim((string) config("services.zalopay.{$key}", ''));
    }

    private function assertConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new BusinessException('Cổng thanh toán ZaloPay chưa được cấu hình thông số kết nối.', 'payment.gateway_not_configured');
        }
    }
}
