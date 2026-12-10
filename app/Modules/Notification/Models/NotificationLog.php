<?php

declare(strict_types=1);

namespace App\Modules\Notification\Models;

use App\Modules\Notification\Enums\NotificationChannelCode;
use App\Modules\Notification\Enums\NotificationStatus;
use App\Modules\Notification\Enums\NotificationType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property NotificationType $type
 * @property NotificationChannelCode $channel
 * @property string $provider
 * @property string $recipient_type
 * @property string|null $recipient
 * @property int|null $order_id
 * @property string|null $related_type
 * @property int|null $related_id
 * @property string|null $subject
 * @property array<string, mixed>|null $payload
 * @property NotificationStatus $status
 * @property bool $retryable
 * @property array<string, mixed>|null $response
 * @property string|null $error
 * @property int $retry_count
 * @property string $dedupe_key
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable $created_at
 */
class NotificationLog extends Model
{
    protected $table = 'notification_logs';

    protected $guarded = ['id'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'type' => NotificationType::class,
            'channel' => NotificationChannelCode::class,
            'status' => NotificationStatus::class,
            'payload' => 'array',
            'response' => 'array',
            'retryable' => 'boolean',
            'retry_count' => 'integer',
            'sent_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
