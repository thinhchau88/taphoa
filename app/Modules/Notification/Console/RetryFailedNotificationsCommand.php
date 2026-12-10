<?php

declare(strict_types=1);

namespace App\Modules\Notification\Console;

use App\Modules\Notification\Services\NotificationService;
use Illuminate\Console\Command;

final class RetryFailedNotificationsCommand extends Command
{
    protected $signature = 'notifications:retry-failed';

    protected $description = 'Đưa lại vào hàng đợi thông báo bị kẹt (PENDING quá lâu) và thông báo lỗi tạm thời (chạy mỗi 15 phút).';

    public function handle(NotificationService $service): int
    {
        $this->info('Đã xếp lại '.$service->requeueStuck().' thông báo.');

        return self::SUCCESS;
    }
}
