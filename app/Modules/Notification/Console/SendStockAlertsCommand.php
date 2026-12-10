<?php

declare(strict_types=1);

namespace App\Modules\Notification\Console;

use App\Modules\Notification\Contracts\Notifier;
use App\Modules\Notification\Services\BusinessNotificationBuilder;
use Illuminate\Console\Command;

final class SendStockAlertsCommand extends Command
{
    protected $signature = 'notifications:stock-alerts';

    protected $description = 'Gửi email tổng hợp cảnh báo tồn kho thấp, hàng hết hạn và sắp hết hạn cho quản trị viên (chạy hằng ngày).';

    public function handle(BusinessNotificationBuilder $builder, Notifier $notifier): int
    {
        $messages = $builder->stockDigest();
        foreach ($messages as $message) {
            $notifier->notify($message);
        }

        $this->info('Đã ghi nhận '.count($messages).' thông báo cảnh báo kho.');

        return self::SUCCESS;
    }
}
