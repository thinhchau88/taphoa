<?php

declare(strict_types=1);

namespace Tests\Feature\Notification;

use App\Modules\Notification\Enums\NotificationStatus;
use App\Modules\Notification\Exceptions\NotificationDeliveryException;
use App\Modules\Notification\Mail\NotificationMail;
use App\Modules\Notification\Models\NotificationLog;
use App\Modules\Notification\Services\NotificationService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

final class NotificationDeliveryTest extends NotificationTestCase
{
    private function svc(): NotificationService
    {
        return app(NotificationService::class);
    }

    public function test_email_is_sent_and_logged(): void
    {
        Mail::fake();
        $id = $this->svc()->notify($this->emailMessage());

        $log = NotificationLog::query()->findOrFail($id);
        $this->assertSame(NotificationStatus::SENT, $log->status);
        Mail::assertSent(NotificationMail::class, 1);
    }

    public function test_email_failure_is_retried_then_marked_failed(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));
        Queue::fake();
        $id = $this->svc()->notify($this->emailMessage());

        try {
            $this->svc()->deliver($id, false);
            $this->fail('Expected retry exception');
        } catch (NotificationDeliveryException) {
        }
        $this->assertSame(NotificationStatus::PENDING, NotificationLog::query()->findOrFail($id)->status);

        $this->svc()->deliver($id, true);
        $log = NotificationLog::query()->findOrFail($id);
        $this->assertSame(NotificationStatus::FAILED, $log->status);
        $this->assertSame(2, $log->retry_count);
    }

    public function test_duplicate_notification_is_not_created_or_sent_twice(): void
    {
        Mail::fake();
        $a = $this->svc()->notify($this->emailMessage('dup'));
        $b = $this->svc()->notify($this->emailMessage('dup'));
        $this->svc()->deliver($a, true);

        $this->assertSame($a, $b);
        $this->assertSame(1, NotificationLog::query()->count());
        Mail::assertSent(NotificationMail::class, 1);
    }

    public function test_invalid_email_recipient_is_skipped(): void
    {
        Mail::fake();
        $id = $this->svc()->notify($this->emailMessage('bad', 'not-an-email'));

        $this->assertSame(NotificationStatus::SKIPPED, NotificationLog::query()->findOrFail($id)->status);
        Mail::assertNothingSent();
    }

    public function test_zalo_without_template_is_skipped_and_explains(): void
    {
        Http::fake();
        $id = $this->svc()->notify($this->zaloMessage());

        $log = NotificationLog::query()->findOrFail($id);
        $this->assertSame(NotificationStatus::SKIPPED, $log->status);
        $this->assertStringContainsString('template', (string) $log->error);
        Http::assertNothingSent();
    }

    public function test_zalo_without_credentials_is_skipped(): void
    {
        config(['services.zalo.access_token' => null]);
        $this->setSetting('notification.zalo_template_payment', 'T1');
        Http::fake();
        $id = $this->svc()->notify($this->zaloMessage());

        $this->assertSame(NotificationStatus::SKIPPED, NotificationLog::query()->findOrFail($id)->status);
        Http::assertNothingSent();
    }

    public function test_zalo_success_sends_expected_body_and_stores_no_token(): void
    {
        $this->setSetting('notification.zalo_template_payment', 'T1');
        Http::fake(['zalo.test/*' => Http::response(['error' => 0, 'message' => 'Success', 'data' => ['msg_id' => 'm1']])]);

        $id = $this->svc()->notify($this->zaloMessage());
        $log = NotificationLog::query()->findOrFail($id);

        $this->assertSame(NotificationStatus::SENT, $log->status);
        Http::assertSent(fn ($r) => $r->hasHeader('access_token', 'TEST_ACCESS_TOKEN_SECRET')
            && $r['phone'] === '84912345678' && $r['template_id'] === 'T1');
        $this->assertStringNotContainsString('TEST_ACCESS_TOKEN_SECRET', json_encode($log->getAttributes(), JSON_UNESCAPED_UNICODE));
    }

    public function test_zalo_permanent_error_fails_without_retry(): void
    {
        $this->setSetting('notification.zalo_template_payment', 'T1');
        Http::fake(['zalo.test/*' => Http::response(['error' => -118, 'message' => 'Bad phone'])]);

        $id = $this->svc()->notify($this->zaloMessage());
        $log = NotificationLog::query()->findOrFail($id);

        $this->assertSame(NotificationStatus::FAILED, $log->status);
        $this->assertSame(0, $log->retry_count);
        Http::assertSentCount(1);
    }

    public function test_zalo_server_error_is_retried_by_the_queue_then_succeeds(): void
    {
        $this->setSetting('notification.zalo_template_payment', 'T1');
        Queue::fake();
        $id = $this->svc()->notify($this->zaloMessage());
        Http::fake(['zalo.test/*' => Http::sequence()
            ->push('oops', 503)
            ->push(['error' => 0, 'message' => 'Success'])]);

        try {
            $this->svc()->deliver($id, false);
            $this->fail('Expected retry exception');
        } catch (NotificationDeliveryException) {
        }
        $log = NotificationLog::query()->findOrFail($id);
        $this->assertSame(NotificationStatus::PENDING, $log->status);
        $this->assertSame(1, $log->retry_count);

        $this->svc()->deliver($id, false);
        $this->assertSame(NotificationStatus::SENT, NotificationLog::query()->findOrFail($id)->status);
    }

    public function test_zalo_timeout_exhausts_retries_and_fails(): void
    {
        $this->setSetting('notification.zalo_template_payment', 'T1');
        Queue::fake();
        $id = $this->svc()->notify($this->zaloMessage());
        Http::fake(['zalo.test/*' => fn () => throw new ConnectionException('timeout')]);

        $this->svc()->deliver($id, true);

        $log = NotificationLog::query()->findOrFail($id);
        $this->assertSame(NotificationStatus::FAILED, $log->status);
        $this->assertNotEmpty($log->error);
    }

    public function test_expired_token_is_refreshed_once_and_resent(): void
    {
        config(['services.zalo.refresh_token' => 'R1', 'services.zalo.app_id' => 'APP', 'services.zalo.app_secret' => 'SECRET']);
        $this->setSetting('notification.zalo_template_payment', 'T1');
        Http::fake([
            'oauth.test/*' => Http::response(['access_token' => 'NEW_TOKEN', 'refresh_token' => 'R2', 'expires_in' => '90000']),
            'zalo.test/*' => Http::sequence()->push(['error' => -124, 'message' => 'expired'])->push(['error' => 0, 'message' => 'ok']),
        ]);

        $id = $this->svc()->notify($this->zaloMessage());

        $this->assertSame(NotificationStatus::SENT, NotificationLog::query()->findOrFail($id)->status);
        Http::assertSent(fn ($r) => $r->hasHeader('access_token', 'NEW_TOKEN'));
        $this->assertStringNotContainsString('NEW_TOKEN', json_encode(NotificationLog::query()->findOrFail($id)->getAttributes()));
    }

    public function test_resend_requeues_failed_notification_only(): void
    {
        $this->setSetting('notification.zalo_template_payment', 'T1');
        Http::fake(['zalo.test/*' => Http::sequence()->push(['error' => -118, 'message' => 'x'])->push(['error' => 0, 'message' => 'ok'])]);
        $id = $this->svc()->notify($this->zaloMessage());
        $this->assertTrue($this->svc()->resend($id));
        $this->assertSame(NotificationStatus::SENT, NotificationLog::query()->findOrFail($id)->status);
        $this->assertFalse($this->svc()->resend($id));
    }
}
