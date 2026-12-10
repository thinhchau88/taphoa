<?php

declare(strict_types=1);

namespace App\Modules\Notification\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Rendered inside the queued delivery job, so it is deliberately not queued again. */
final class NotificationMail extends Mailable
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        private readonly string $mailSubject,
        private readonly string $emailView,
        private readonly array $data,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    public function content(): Content
    {
        return new Content(view: $this->emailView, with: ['data' => $this->data, 'subject' => $this->mailSubject]);
    }
}
