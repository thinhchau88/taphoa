<?php

declare(strict_types=1);

namespace App\Modules\Notification\DTOs;

use App\Modules\Notification\Enums\NotificationStatus;

final readonly class ChannelResult
{
    /**
     * @param  array<string, mixed>  $response  sanitised provider response (no tokens)
     */
    private function __construct(
        public NotificationStatus $status,
        public bool $retryable,
        public array $response,
        public ?string $error,
    ) {}

    /**
     * @param  array<string, mixed>  $response
     */
    public static function sent(array $response = []): self
    {
        return new self(NotificationStatus::SENT, false, $response, null);
    }

    /**
     * @param  array<string, mixed>  $response
     */
    public static function retryable(string $error, array $response = []): self
    {
        return new self(NotificationStatus::FAILED, true, $response, $error);
    }

    /**
     * @param  array<string, mixed>  $response
     */
    public static function permanent(string $error, array $response = []): self
    {
        return new self(NotificationStatus::FAILED, false, $response, $error);
    }

    public static function skipped(string $reason): self
    {
        return new self(NotificationStatus::SKIPPED, false, [], $reason);
    }
}
