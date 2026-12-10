<?php

declare(strict_types=1);

namespace App\Modules\Payment\Gateways;

use App\Shared\Exceptions\BusinessException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Small helpers shared by the provider implementations. */
final class GatewaySupport
{
    public static function hmacSha256(string $data, string $key): string
    {
        return hash_hmac('sha256', $data, $key);
    }

    /** Constant-time comparison of two hex signatures. */
    public static function signaturesMatch(string $expected, string $given): bool
    {
        return $given !== '' && hash_equals(strtolower($expected), strtolower($given));
    }

    public static function client(int $timeoutSeconds): PendingRequest
    {
        // No ->retry(): a repeated create call could open a second payable order at the provider.
        return Http::timeout(max(5, $timeoutSeconds))->connectTimeout(10)->acceptJson();
    }

    /**
     * Run an HTTP call and turn every transport problem into one safe BusinessException. The
     * exception message never contains the provider's response body or any credential.
     *
     * @param  callable(): Response  $call
     * @return array<string, mixed>
     */
    public static function json(string $provider, string $operation, callable $call): array
    {
        try {
            $response = $call();
        } catch (ConnectionException $e) {
            Log::channel('payments')->warning("{$provider} {$operation}: connection failed", ['reason' => class_basename($e)]);

            throw new BusinessException("Không kết nối được cổng thanh toán {$provider}. Vui lòng thử lại sau.", 'payment.gateway_unavailable');
        }

        $data = $response->json();
        if (! $response->successful() || ! is_array($data)) {
            Log::channel('payments')->warning("{$provider} {$operation}: unusable response", ['http_status' => $response->status()]);

            throw new BusinessException("Cổng thanh toán {$provider} phản hồi không hợp lệ. Vui lòng thử lại sau.", 'payment.gateway_unavailable');
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $secretKeys
     * @return array<string, mixed>
     */
    public static function withoutSecrets(array $payload, array $secretKeys): array
    {
        foreach ($secretKeys as $key) {
            unset($payload[$key]);
        }

        return $payload;
    }
}
