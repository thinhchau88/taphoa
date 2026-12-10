<?php

declare(strict_types=1);

namespace App\Modules\Notification\Contracts;

use App\Modules\Notification\DTOs\ChannelResult;
use App\Modules\Notification\DTOs\NotificationMessage;
use App\Modules\Notification\Enums\NotificationChannelCode;

/** A delivery provider (email, Zalo ZNS, later SMS...). Never throws for provider errors: returns a ChannelResult. */
interface NotificationChannel
{
    public function code(): NotificationChannelCode;

    public function provider(): string;

    /** Null when the channel can send; otherwise the reason it cannot (shown in the log as SKIPPED). */
    public function notReadyReason(NotificationMessage $message): ?string;

    public function send(NotificationMessage $message): ChannelResult;
}
