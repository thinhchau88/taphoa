<?php

declare(strict_types=1);

namespace App\Modules\Payment\Console;

use App\Modules\Payment\Contracts\PendingGatewayPayments;
use Illuminate\Console\Command;

final class QueryPendingPaymentsCommand extends Command
{
    protected $signature = 'payments:query-pending';

    protected $description = 'Hỏi MoMo/ZaloPay về trạng thái các thanh toán trực tuyến đang chờ (phòng khi mất callback).';

    public function handle(PendingGatewayPayments $pending): int
    {
        $stats = $pending->queryPending();
        $this->line(sprintf(
            'Đã kiểm tra %d: thành công %d, thất bại %d, còn chờ %d, lỗi %d.',
            $stats['checked'], $stats['paid'], $stats['failed'], $stats['still_pending'], $stats['errors'],
        ));

        return self::SUCCESS;
    }
}
