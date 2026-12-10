<?php

declare(strict_types=1);

namespace App\Modules\Notification\Jobs;

use App\Modules\Notification\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** Delivers one notification log. Retries with back-off; records FAILED when the queue gives up. */
final class SendNotificationJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries;

    public function __construct(public readonly int $logId)
    {
        $this->tries = (int) config('notification.tries', 5);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        /** @var list<int> $backoff */
        $backoff = config('notification.backoff', [30, 120, 600, 1800]);

        return $backoff;
    }

    public function handle(NotificationService $service): void
    {
        $service->deliver($this->logId, $this->attempts() >= $this->tries);
    }

    public function failed(Throwable $exception): void
    {
        app(NotificationService::class)->markFailed($this->logId, $exception->getMessage());
    }
}
