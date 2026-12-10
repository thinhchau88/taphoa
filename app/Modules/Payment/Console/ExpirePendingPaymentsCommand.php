<?php

declare(strict_types=1);

namespace App\Modules\Payment\Console;

use App\Modules\Payment\Contracts\PendingGatewayPayments;
use Illuminate\Console\Command;

final class ExpirePendingPaymentsCommand extends Command
{
    protected $signature = 'payments:expire-pending';

    protected $description = 'Hết hạn các thanh toán trực tuyến quá hạn và hủy đơn chưa thanh toán (nhả tồn kho).';

    public function handle(PendingGatewayPayments $pending): int
    {
        $stats = $pending->expirePending();
        $this->line(sprintf(
            'Đã kiểm tra %d: đã thanh toán %d, hết hạn %d, hủy đơn %d, lỗi %d.',
            $stats['checked'], $stats['paid'], $stats['expired'], $stats['orders_cancelled'], $stats['errors'],
        ));

        return self::SUCCESS;
    }
}
