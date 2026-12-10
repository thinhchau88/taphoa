<?php

declare(strict_types=1);

namespace Tests\Feature\Notification;

use App\Modules\Notification\Enums\NotificationChannelCode;
use App\Modules\Notification\Enums\NotificationStatus;
use App\Modules\Notification\Models\NotificationLog;
use App\Modules\Order\Events\OrderPaid;
use App\Modules\Order\Events\OrderPlaced;
use Illuminate\Support\Facades\Mail;

final class NotificationWiringTest extends NotificationTestCase
{
    public function test_paid_online_order_notifies_configured_admin_recipients_once(): void
    {
        Mail::fake();
        $this->setSetting('notification.admin_emails', 'boss@example.com, ops@example.com');
        $order = $this->order($this->customer('An', '0912345678', 'an@example.com'));

        event(new OrderPaid($order->id, $order->code));
        event(new OrderPaid($order->id, $order->code));

        $logs = NotificationLog::query()->where('channel', NotificationChannelCode::EMAIL)->where('type', 'ORDER_PAID')->get();
        $this->assertEqualsCanonicalizing(['boss@example.com', 'ops@example.com'], $logs->pluck('recipient')->all());
        $this->assertTrue($logs->every(fn ($l) => $l->order_id === $order->id && $l->status === NotificationStatus::SENT));
    }

    public function test_no_recipients_configured_is_recorded_as_skipped(): void
    {
        Mail::fake();
        $this->setSetting('notification.admin_emails', '');
        $order = $this->order($this->customer('An', '0912345678'));

        event(new OrderPaid($order->id, $order->code));

        $log = NotificationLog::query()->where('type', 'ORDER_PAID')->where('channel', 'EMAIL')->first();
        $this->assertNotNull($log);
        $this->assertSame(NotificationStatus::SKIPPED, $log->status);
        Mail::assertNothingSent();
    }

    public function test_customer_gets_order_placed_email(): void
    {
        Mail::fake();
        $order = $this->order($this->customer('An', '0912345678', 'an@example.com'), ['customer_email' => 'an@example.com']);

        event(new OrderPlaced($order->id, $order->code, 'ONLINE', (int) $order->customer_id));

        $this->assertTrue(NotificationLog::query()->where('recipient', 'an@example.com')->where('type', 'ORDER_PLACED')->exists());
    }

    public function test_stock_alert_command_runs(): void
    {
        Mail::fake();
        $this->setSetting('notification.admin_emails', 'boss@example.com');
        $this->artisan('notifications:stock-alerts')->assertExitCode(0);
        $this->artisan('notifications:retry-failed')->assertExitCode(0);
    }
}
