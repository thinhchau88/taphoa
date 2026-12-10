<?php

declare(strict_types=1);

namespace App\Modules\Report\Contracts;

use App\Modules\Report\DTOs\DashboardData;
use App\Modules\Report\DTOs\DateRange;

interface DashboardMetrics
{
    /**
     * @param  bool  $financial  include revenue, profit, collections, debt and charts (report.financial)
     * @param  bool  $orders  include order counts (order.view)
     * @param  bool  $customers  include customer counts (customer.view)
     * @param  bool  $stock  include low-stock and expiry counts (inventory.view)
     */
    public function snapshot(DateRange $range, bool $financial, bool $orders, bool $customers, bool $stock): DashboardData;
}
