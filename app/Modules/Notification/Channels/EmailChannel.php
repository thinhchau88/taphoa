<?php

declare(strict_types=1);

namespace App\Modules\Notification\Channels;

use App\Modules\Notification\Contracts\NotificationChannel;
use App\Modules\Notification\DTOs\ChannelResult;
use App\Modules\Notification\DTOs\NotificationMessage;
use App\Modules\Notification\Enums\NotificationChannelCode;
use App\Modules\Notification\Mail\NotificationMail;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class EmailChannel implements NotificationChannel
{
    public function code(): NotificationChannelCode
    {
        return NotificationChannelCode::EMAIL;
    }

    public function provider(): string
    {
        return 'mail:'.(string) config('mail.default', 'log');
    }

    public function notReadyReason(NotificationMessage $message): ?string
    {
        if (filter_var($message->recipient, FILTER_VALIDATE_EMAIL) === false) {
            return 'Địa chỉ email người nhận không hợp lệ.';
        }

        return null;
    }

    public function send(NotificationMessage $message): ChannelResult
    {
        try {
            Mail::to((string) $message->recipient)->send(
                new NotificationMail($message->subject, $message->type->emailView(), $message->data),
            );
        } catch (Throwable $e) {
            return ChannelResult::retryable('Gửi email thất bại: '.mb_substr($e->getMessage(), 0, 300), ['mailer' => (string) config('mail.default')]);
        }

        return ChannelResult::sent(['mailer' => (string) config('mail.default')]);
    }
}
