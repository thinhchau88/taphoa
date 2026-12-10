<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Report\Contracts\DashboardMetrics;
use App\Modules\Report\DTOs\DateRange;
use App\Shared\Contracts\AuthorizableAdmin;
use App\Shared\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardMetrics $metrics, BusinessTime $time): View
    {
        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');
        $gate = Gate::forUser($admin);

        $from = $request->query('from');
        $to = $request->query('to');
        $range = DateRange::fromInput(is_string($from) ? $from : null, is_string($to) ? $to : null, $time);

        $today = CarbonImmutable::parse($time->businessDate());
        $presets = [
            'Hôm nay' => [$today->toDateString(), $today->toDateString()],
            '7 ngày' => [$today->subDays(6)->toDateString(), $today->toDateString()],
            'Tháng này' => [$today->startOfMonth()->toDateString(), $today->toDateString()],
            'Tháng trước' => [$today->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->subMonthNoOverflow()->endOfMonth()->toDateString()],
        ];

        return view('admin.dashboard', [
            'adminName' => $admin->adminName(),
            'isSuperAdmin' => $admin->isSuperAdmin(),
            'data' => $metrics->snapshot(
                range: $range,
                financial: $gate->allows('report.financial'),
                orders: $gate->allows('order.view'),
                customers: $gate->allows('customer.view'),
                stock: $gate->allows('inventory.view'),
            ),
            'presets' => $presets,
            'canOpenReports' => $gate->allows('report.view'),
        ]);
    }
}
