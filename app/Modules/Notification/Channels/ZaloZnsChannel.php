<?php

declare(strict_types=1);

namespace App\Modules\Notification\Channels;

use App\Modules\Notification\Contracts\NotificationChannel;
use App\Modules\Notification\DTOs\ChannelResult;
use App\Modules\Notification\DTOs\NotificationMessage;
use App\Modules\Notification\Enums\NotificationChannelCode;
use App\Modules\Notification\Services\ZaloTokenManager;
use App\Modules\Setting\Contracts\SettingReader;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Zalo Notification Service (ZNS): template-based messages sent from a verified Official Account.
 * A personal Zalo account cannot be used. Nothing is sent unless the OA credentials AND an approved
 * template id for the notification type are configured; otherwise the log says exactly what is missing.
 */
final class ZaloZnsChannel implements NotificationChannel
{
    public function __construct(
        private readonly ZaloTokenManager $tokens,
        private readonly SettingReader $settings,
    ) {}

    public function code(): NotificationChannelCode
    {
        return NotificationChannelCode::ZALO;
    }

    public function provider(): string
    {
        return 'zalo_zns';
    }

    public function notReadyReason(NotificationMessage $message): ?string
    {
        if (! $this->tokens->isUsable()) {
            return 'Chưa cấu hình Zalo OA: cần ZALO_OA_ACCESS_TOKEN hoặc (ZALO_OA_REFRESH_TOKEN + ZALO_APP_ID + ZALO_APP_SECRET).';
        }

        $setting = $message->type->zaloTemplateSetting();
        if ($setting === null || trim($this->settings->string($setting)) === '') {
            return 'Chưa cấu hình ID template ZNS đã được Zalo duyệt ('.($setting ?? 'không hỗ trợ loại này').').';
        }

        if (self::normalisePhone((string) $message->recipient) === null) {
            return 'Số điện thoại người nhận không hợp lệ cho Zalo.';
        }

        return null;
    }

    public function send(NotificationMessage $message): ChannelResult
    {
        $phone = self::normalisePhone((string) $message->recipient);
        $setting = $message->type->zaloTemplateSetting();
        $templateId = $setting !== null ? trim($this->settings->string($setting)) : '';
        if ($phone === null || $templateId === '') {
            return ChannelResult::skipped('Thiếu số điện thoại hoặc ID template ZNS.');
        }

        $body = [
            'phone' => $phone,
            'template_id' => $templateId,
            'template_data' => $this->templateData($message),
            'tracking_id' => 'tp-'.substr(sha1($message->dedupeKey), 0, 24),
        ];

        $token = $this->tokens->accessToken();
        if ($token === null) {
            $refreshed = $this->tokens->refresh();
            if (! $refreshed['ok']) {
                return $this->refreshFailure($refreshed);
            }
            $token = $this->tokens->accessToken();
        }

        $result = $this->post($body, (string) $token);

        // Expired access token: refresh once and repeat once.
        if ($result instanceof Response && $this->errorCode($result) !== null && in_array($this->errorCode($result), (array) config('notification.zalo.token_error_codes', []), true)) {
            $refreshed = $this->tokens->refresh();
            if (! $refreshed['ok']) {
                return $this->refreshFailure($refreshed);
            }
            $result = $this->post($body, (string) $this->tokens->accessToken());
        }

        return $this->interpret($result);
    }

    public static function normalisePhone(string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '84') && strlen($digits) === 11) {
            return $digits;
        }
        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            return '84'.substr($digits, 1);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function post(array $body, string $token): Response|ChannelResult
    {
        $url = rtrim((string) config('services.zalo.api_base'), '/').(string) config('notification.zalo.send_path');

        try {
            return Http::withHeaders(['access_token' => $token])
                ->acceptJson()
                ->asJson()
                ->timeout((int) config('services.zalo.timeout', 15))
                ->post($url, $body);
        } catch (ConnectionException $e) {
            return ChannelResult::retryable('Không kết nối được Zalo ZNS (timeout hoặc lỗi mạng).');
        }
    }

    private function interpret(Response|ChannelResult $result): ChannelResult
    {
        if ($result instanceof ChannelResult) {
            return $result;
        }

        $json = $result->json();
        $code = $this->errorCode($result);
        $message = is_array($json) ? (string) ($json['message'] ?? '') : '';
        $data = is_array($json) && is_array($json['data'] ?? null) ? $json['data'] : [];
        $sanitised = array_filter([
            'http' => $result->status(),
            'error' => $code,
            'message' => $message !== '' ? mb_substr($message, 0, 300) : null,
            'msg_id' => $data['msg_id'] ?? null,
            'quota' => $data['quota'] ?? null,
        ], fn ($v) => $v !== null);

        if ($result->status() === 429 || $result->serverError()) {
            return ChannelResult::retryable("Zalo trả về HTTP {$result->status()}.", $sanitised);
        }

        if ($result->successful() && $code === 0) {
            return ChannelResult::sent($sanitised);
        }

        if ($code !== null && in_array($code, (array) config('notification.zalo.retryable_error_codes', []), true)) {
            return ChannelResult::retryable("Zalo báo lỗi tạm thời (mã {$code}): {$message}", $sanitised);
        }

        return ChannelResult::permanent('Zalo từ chối tin nhắn'.($code !== null ? " (mã {$code})" : " (HTTP {$result->status()})").($message !== '' ? ": {$message}" : '').'.', $sanitised);
    }

    private function errorCode(Response $response): ?int
    {
        $json = $response->json();

        return is_array($json) && isset($json['error']) && is_numeric($json['error']) ? (int) $json['error'] : null;
    }

    /**
     * @param  array{ok: bool, retryable: bool, error: string|null}  $refreshed
     */
    private function refreshFailure(array $refreshed): ChannelResult
    {
        $error = (string) $refreshed['error'];

        return $refreshed['retryable'] ? ChannelResult::retryable($error) : ChannelResult::permanent($error);
    }

    /**
     * Only the parameters the approved template defines (config/notification.php) are sent.
     *
     * @return array<string, string>
     */
    private function templateData(NotificationMessage $message): array
    {
        /** @var list<string> $names */
        $names = (array) config('notification.zalo.params.'.$message->type->zaloParamsKey(), []);
        $out = [];
        foreach ($names as $name) {
            $out[$name] = (string) ($message->data[$name] ?? '');
        }

        return $out;
    }
}
