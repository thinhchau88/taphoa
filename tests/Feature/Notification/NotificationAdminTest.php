<?php

declare(strict_types=1);

namespace Tests\Feature\Notification;

use App\Modules\Notification\Enums\NotificationStatus;
use App\Modules\Notification\Models\NotificationLog;
use App\Modules\Notification\Services\NotificationService;
use Illuminate\Support\Facades\Mail;

final class NotificationAdminTest extends NotificationTestCase
{
    public function test_super_admin_sees_list_and_detail_and_can_resend(): void
    {
        Mail::fake();
        $this->setSetting('notification.admin_emails', '');
        $id = app(NotificationService::class)->notify($this->emailMessage('x', 'bad'));
        $this->assertSame(NotificationStatus::SKIPPED, NotificationLog::query()->findOrFail($id)->status);
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')->get(route('admin.notifications.index', ['status' => 'SKIPPED']))
            ->assertOk()->assertSee('Nhật ký thông báo');
        $this->actingAs($admin, 'admin')->get(route('admin.notifications.show', $id))->assertOk();
        $this->actingAs($admin, 'admin')->post(route('admin.notifications.resend', $id))->assertRedirect();
    }

    public function test_cashier_is_forbidden(): void
    {
        $cashier = $this->cashier();

        $this->actingAs($cashier, 'admin')->get(route('admin.notifications.index'))->assertForbidden();
    }

    public function test_guest_is_redirected(): void
    {
        $this->get(route('admin.notifications.index'))->assertRedirect();
    }
}
