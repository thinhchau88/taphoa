<?php

declare(strict_types=1);

namespace App\Modules\Notification\Contracts;

use App\Modules\Notification\DTOs\NotificationMessage;

interface Notifier
{
    /**
     * Record the notification and queue its delivery. Idempotent per dedupe key. Never throws.
     *
     * @return int|null the log id, or null when nothing was recorded
     */
    public function notify(NotificationMessage $message): ?int;

    /** Fresh attempt for a FAILED or SKIPPED log (manual resend). */
    public function resend(int $logId): bool;
}
