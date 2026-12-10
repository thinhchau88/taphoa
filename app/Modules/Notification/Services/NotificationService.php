<?php

declare(strict_types=1);

namespace App\Modules\Notification\Services;

use App\Modules\Notification\Contracts\NotificationChannel;
use App\Modules\Notification\Contracts\Notifier;
use App\Modules\Notification\DTOs\ChannelResult;
use App\Modules\Notification\DTOs\NotificationMessage;
use App\Modules\Notification\Enums\NotificationChannelCode;
use App\Modules\Notification\Enums\NotificationStatus;
use App\Modules\Notification\Exceptions\NotificationDeliveryException;
use App\Modules\Notification\Jobs\SendNotificationJob;
use App\Modules\Notification\Models\NotificationLog;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Records notifications and drives their delivery. The log row is the single source of truth:
 * the unique `dedupe_key` stops the same notification being created twice, and a row that is
 * already SENT is never sent again, even if its queue job runs twice.
 */
final class NotificationService implements Notifier
{
    /** @var array<string, NotificationChannel> */
    private array $channels = [];

    /**
     * @param  iterable<NotificationChannel>  $channels
     */
    public function __construct(
        iterable $channels,
        private readonly BusinessTime $time,
    ) {
        foreach ($channels as $channel) {
            $this->channels[$channel->code()->value] = $channel;
        }
    }

    public function notify(NotificationMessage $message): ?int
    {
        try {
            $existing = NotificationLog::query()->where('dedupe_key', $message->dedupeKey)->value('id');
            if ($existing !== null) {
                return (int) $existing;
            }

            $channel = $this->channel($message->channel);
            $reason = $this->readinessReason($channel, $message);

            try {
                $log = NotificationLog::query()->create([
                    'type' => $message->type,
                    'channel' => $message->channel,
                    'provider' => $channel->provider(),
                    'recipient_type' => $message->recipientType,
                    'recipient' => $message->recipient,
                    'order_id' => $message->orderId,
                    'related_type' => $message->relatedType,
                    'related_id' => $message->relatedId,
                    'subject' => $message->subject,
                    'payload' => ['data' => $message->data],
                    'status' => $reason === null ? NotificationStatus::PENDING : NotificationStatus::SKIPPED,
                    'retryable' => $reason === null,
                    'error' => $reason,
                    'retry_count' => 0,
                    'dedupe_key' => $message->dedupeKey,
                ]);
            } catch (UniqueConstraintViolationException) {
                return (int) NotificationLog::query()->where('dedupe_key', $message->dedupeKey)->value('id');
            }

            if ($reason === null) {
                SendNotificationJob::dispatch($log->id)->afterCommit();
            } else {
                Log::info('notification.skipped', ['log_id' => $log->id, 'type' => $message->type->value, 'reason' => $reason]);
            }

            return $log->id;
        } catch (Throwable $e) {
            // A notification problem must never reach the business flow that raised the event.
            Log::error('notification.record_failed', ['type' => $message->type->value, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * One delivery attempt. On a retryable failure before the last attempt the log stays PENDING and
     * a NotificationDeliveryException makes the queue retry with back-off.
     *
     * @throws NotificationDeliveryException
     */
    public function deliver(int $logId, bool $finalAttempt): void
    {
        $lock = Cache::lock('notification-delivery:'.$logId, 120);
        if (! $lock->get()) {
            return; // another worker is delivering this very notification
        }

        try {
            $log = NotificationLog::query()->find($logId);
            if ($log === null || $log->status === NotificationStatus::SENT || $log->status === NotificationStatus::SKIPPED) {
                return; // duplicate job: already delivered
            }

            $message = $this->toMessage($log);
            $channel = $this->channel($log->channel);

            $reason = $this->readinessReason($channel, $message);
            if ($reason !== null) {
                $this->record($log, ChannelResult::skipped($reason), false);

                return;
            }

            try {
                $result = $channel->send($message);
            } catch (Throwable $e) {
                $result = ChannelResult::retryable('Lỗi không mong đợi: '.mb_substr($e->getMessage(), 0, 300));
            }

            if ($result->status === NotificationStatus::FAILED && $result->retryable && ! $finalAttempt) {
                $log->forceFill([
                    'status' => NotificationStatus::PENDING,
                    'error' => $result->error,
                    'response' => $result->response ?: null,
                    'retry_count' => $log->retry_count + 1,
                ])->save();

                throw new NotificationDeliveryException($result->error ?? 'Gửi thông báo thất bại, sẽ thử lại.');
            }

            $this->record($log, $result, true);
        } finally {
            $lock->release();
        }
    }

    /** Called by the job's failed() hook when the queue gives up (all tries used or unhandled error). */
    public function markFailed(int $logId, string $error): void
    {
        $log = NotificationLog::query()->find($logId);
        if ($log === null || $log->status === NotificationStatus::SENT) {
            return;
        }

        $log->forceFill([
            'status' => NotificationStatus::FAILED,
            'error' => mb_substr($error, 0, 1000),
        ])->save();
    }

    public function resend(int $logId): bool
    {
        $log = NotificationLog::query()->find($logId);
        if ($log === null || ! in_array($log->status, [NotificationStatus::FAILED, NotificationStatus::SKIPPED], true)) {
            return false;
        }

        $log->forceFill(['status' => NotificationStatus::PENDING, 'retryable' => true, 'error' => null])->save();
        SendNotificationJob::dispatch($log->id);

        return true;
    }

    /**
     * Re-queue what the queue lost or what failed only temporarily (scheduled `notifications:retry-failed`).
     */
    public function requeueStuck(): int
    {
        $count = 0;
        $stuckBefore = $this->time->now()->subMinutes((int) config('notification.stuck_after_minutes', 15));
        $maxRetries = (int) config('notification.max_total_retries', 8);

        $logs = NotificationLog::query()
            ->where(function ($q) use ($stuckBefore, $maxRetries): void {
                $q->where(fn ($p) => $p->where('status', NotificationStatus::PENDING->value)->where('updated_at', '<', $stuckBefore))
                    ->orWhere(fn ($f) => $f->where('status', NotificationStatus::FAILED->value)->where('retryable', true)->where('retry_count', '<', $maxRetries));
            })
            ->limit(200)
            ->get();

        foreach ($logs as $log) {
            $log->forceFill(['status' => NotificationStatus::PENDING])->save();
            SendNotificationJob::dispatch($log->id);
            $count++;
        }

        return $count;
    }

    private function record(NotificationLog $log, ChannelResult $result, bool $countAttempt): void
    {
        $attributes = [
            'status' => $result->status,
            'retryable' => $result->status === NotificationStatus::FAILED && $result->retryable,
            'response' => $result->response ?: null,
            'error' => $result->error,
        ];
        if ($result->status === NotificationStatus::SENT) {
            $attributes['sent_at'] = $this->time->now();
        }
        if ($countAttempt && $result->status === NotificationStatus::FAILED && $result->retryable) {
            $attributes['retry_count'] = $log->retry_count + 1;
        }

        $log->forceFill($attributes)->save();
    }

    private function readinessReason(NotificationChannel $channel, NotificationMessage $message): ?string
    {
        if ($message->recipient === null || trim($message->recipient) === '') {
            return 'Chưa cấu hình người nhận cho loại thông báo này.';
        }

        return $channel->notReadyReason($message);
    }

    private function channel(NotificationChannelCode $code): NotificationChannel
    {
        return $this->channels[$code->value] ?? throw new \LogicException("Kênh thông báo {$code->value} chưa đăng ký.");
    }

    private function toMessage(NotificationLog $log): NotificationMessage
    {
        /** @var array<string, mixed> $data */
        $data = $log->payload['data'] ?? [];

        return new NotificationMessage(
            type: $log->type,
            channel: $log->channel,
            recipientType: $log->recipient_type,
            recipient: $log->recipient,
            orderId: $log->order_id,
            subject: (string) $log->subject,
            data: $data,
            dedupeKey: $log->dedupe_key,
            relatedType: $log->related_type,
            relatedId: $log->related_id,
        );
    }
}
