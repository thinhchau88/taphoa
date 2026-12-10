<?php

declare(strict_types=1);

namespace App\Modules\Notification\DTOs;

use App\Modules\Notification\Enums\NotificationChannelCode;
use App\Modules\Notification\Enums\NotificationType;

/** One notification for one recipient on one channel. `data` holds only display values, never secrets. */
final readonly class NotificationMessage
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public NotificationType $type,
        public NotificationChannelCode $channel,
        public string $recipientType,
        public ?string $recipient,
        public ?int $orderId,
        public string $subject,
        public array $data,
        public string $dedupeKey,
        public ?string $relatedType = null,
        public ?int $relatedId = null,
    ) {}
}
