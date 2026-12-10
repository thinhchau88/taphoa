<?php

declare(strict_types=1);

namespace Tests\Feature\Notification;

use App\Modules\Notification\DTOs\NotificationMessage;
use App\Modules\Notification\Enums\NotificationChannelCode;
use App\Modules\Notification\Enums\NotificationType;
use App\Modules\Setting\Contracts\SettingReader;
use App\Modules\Setting\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\AdminManagement\AdminManagementTestCase;

abstract class NotificationTestCase extends AdminManagementTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'services.zalo.access_token' => 'TEST_ACCESS_TOKEN_SECRET',
            'services.zalo.refresh_token' => null,
            'services.zalo.app_id' => null,
            'services.zalo.app_secret' => null,
            'services.zalo.api_base' => 'https://zalo.test',
            'services.zalo.oauth_base' => 'https://oauth.test',
        ]);
    }

    protected function setSetting(string $key, string $value): void
    {
        [$group, $name] = explode('.', $key, 2);
        Setting::query()->where('group', $group)->where('key', $name)->update(['value' => $value]);
        app(SettingReader::class)->flush();
    }

    protected function zaloMessage(string $dedupe = 'k1', string $phone = '0912345678', NotificationType $type = NotificationType::PAYMENT_CONFIRMED): NotificationMessage
    {
        return new NotificationMessage(
            type: $type,
            channel: NotificationChannelCode::ZALO,
            recipientType: 'CUSTOMER',
            recipient: $phone,
            orderId: null,
            subject: 'Test',
            data: ['order_code' => 'ON-1', 'customer_name' => 'An', 'amount' => '100.000 ₫', 'payment_method' => 'MOMO', 'date' => '01/01/2026', 'status' => 'Đã xác nhận'],
            dedupeKey: $dedupe,
        );
    }

    protected function emailMessage(string $dedupe = 'e1', string $to = 'a@example.com'): NotificationMessage
    {
        return new NotificationMessage(
            type: NotificationType::ORDER_PAID,
            channel: NotificationChannelCode::EMAIL,
            recipientType: 'ADMIN',
            recipient: $to,
            orderId: null,
            subject: 'Đơn mới',
            data: ['order_code' => 'ON-1', 'customer_name' => 'An', 'amount' => '100.000 ₫', 'status' => 'Đã thanh toán', 'date' => '01/01/2026'],
            dedupeKey: $dedupe,
        );
    }
}
