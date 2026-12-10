<?php

declare(strict_types=1);

namespace App\Modules\Notification\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Holds the Zalo Official Account access token.
 *
 * The first tokens come from the environment (ZALO_OA_ACCESS_TOKEN / ZALO_OA_REFRESH_TOKEN).
 * Zalo refresh tokens are single-use, so after every refresh the NEW pair is kept in the cache
 * store and preferred over the environment values. Tokens are never logged or put in notification
 * logs. If the cache is flushed while the environment still holds a spent refresh token, refresh
 * fails clearly and the operator must authorise the OA again (see docs/zalo-integration.md).
 */
final class ZaloTokenManager
{
    private const ACCESS_KEY = 'notification.zalo.access_token';

    private const REFRESH_KEY = 'notification.zalo.refresh_token';

    public function accessToken(): ?string
    {
        $token = Cache::get(self::ACCESS_KEY) ?? config('services.zalo.access_token');

        return is_string($token) && $token !== '' ? $token : null;
    }

    public function canRefresh(): bool
    {
        return $this->refreshToken() !== null
            && filled(config('services.zalo.app_id'))
            && filled(config('services.zalo.app_secret'));
    }

    /** True when an access token exists or can be obtained. */
    public function isUsable(): bool
    {
        return $this->accessToken() !== null || $this->canRefresh();
    }

    /**
     * Exchange the refresh token for a new pair.
     *
     * @return array{ok: bool, retryable: bool, error: string|null}
     */
    public function refresh(): array
    {
        if (! $this->canRefresh()) {
            return ['ok' => false, 'retryable' => false, 'error' => 'Thiếu ZALO_APP_ID, ZALO_APP_SECRET hoặc refresh token để làm mới access token.'];
        }

        $lock = Cache::lock('notification-zalo-refresh', 30);
        if (! $lock->get()) {
            // Another worker is refreshing; the caller retries and will read the new token.
            return ['ok' => false, 'retryable' => true, 'error' => 'Đang có tiến trình khác làm mới access token Zalo.'];
        }

        try {
            $url = rtrim((string) config('services.zalo.oauth_base'), '/').(string) config('notification.zalo.refresh_path');

            try {
                $response = Http::asForm()
                    ->withHeaders(['secret_key' => (string) config('services.zalo.app_secret')])
                    ->timeout((int) config('services.zalo.timeout', 15))
                    ->post($url, [
                        'refresh_token' => $this->refreshToken(),
                        'app_id' => (string) config('services.zalo.app_id'),
                        'grant_type' => 'refresh_token',
                    ]);
            } catch (ConnectionException $e) {
                // No response at all: the refresh token cannot have been consumed, so a retry is safe.
                return ['ok' => false, 'retryable' => true, 'error' => 'Không kết nối được máy chủ OAuth Zalo.'];
            }

            $json = $response->json();
            $access = is_array($json) ? ($json['access_token'] ?? null) : null;
            $refresh = is_array($json) ? ($json['refresh_token'] ?? null) : null;

            if (! $response->successful() || ! is_string($access) || $access === '') {
                $code = is_array($json) ? ($json['error'] ?? $json['error_name'] ?? null) : null;
                $reason = is_array($json) ? ($json['error_description'] ?? $json['error_reason'] ?? $json['message'] ?? null) : null;
                Log::warning('notification.zalo.refresh_failed', ['http' => $response->status(), 'code' => $code]);

                return [
                    'ok' => false,
                    'retryable' => false,
                    'error' => 'Làm mới access token Zalo thất bại (HTTP '.$response->status().($code !== null ? ", mã {$code}" : '').')'.($reason !== null ? ': '.mb_substr((string) $reason, 0, 200) : '').'. Cần cấp quyền lại cho OA.',
                ];
            }

            $expires = (int) ($json['expires_in'] ?? 0);
            Cache::put(self::ACCESS_KEY, $access, now()->addSeconds($expires > 120 ? $expires - 60 : 3600));
            if (is_string($refresh) && $refresh !== '') {
                Cache::put(self::REFRESH_KEY, $refresh, now()->addDays(90));
            }

            return ['ok' => true, 'retryable' => false, 'error' => null];
        } finally {
            $lock->release();
        }
    }

    private function refreshToken(): ?string
    {
        $token = Cache::get(self::REFRESH_KEY) ?? config('services.zalo.refresh_token');

        return is_string($token) && $token !== '' ? $token : null;
    }
}
