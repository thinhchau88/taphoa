<?php

declare(strict_types=1);

namespace App\Modules\Report\Services;

use App\Modules\Report\Contracts\DashboardMetrics;
use App\Modules\Report\DTOs\DashboardData;
use App\Modules\Report\DTOs\DateRange;
use App\Modules\Setting\Contracts\SettingReader;
use App\Shared\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard figures. Every figure is a single indexed SQL aggregate over the stored snapshots
 * (never current prices or costs) and is NOT cached: money figures must be exact the moment a
 * sale, payment or debt is posted (see docs/dashboard.md "Caching").
 */
final class DashboardService implements DashboardMetrics
{
    public function __construct(
        private readonly BusinessTime $time,
        private readonly SettingReader $settings,
    ) {}

    public function snapshot(DateRange $range, bool $financial, bool $orders, bool $customers, bool $stock): DashboardData
    {
        $series = [];
        $methods = [];
        $top = [];
        if ($financial) {
            $series = $this->revenueSeries($range);
            $methods = $this->paymentMethods($range);
            $top = $this->topProducts($range);
        }

        return new DashboardData(
            range: $range,
            financial: $financial ? $this->financial($range) : null,
            debt: $financial ? $this->debt() : null,
            orders: $orders ? $this->orders($range) : null,
            customers: $customers ? $this->customers($range) : null,
            stock: $stock ? $this->stock() : null,
            revenueSeries: $series,
            paymentMethods: $methods,
            topProducts: $top,
        );
    }

    /**
     * @return array{net_revenue: string, online_revenue: string, pos_revenue: string, shipping_income: string, cogs: string, gross_profit: string, margin_percent: string, completed_orders: int, collected_sales: string, collected_debt: string, refunds_paid: string, net_collected: string}
     */
    private function financial(DateRange $range): array
    {
        $rows = DB::table('orders')
            ->where('status', '<>', 'CANCELLED')
            ->whereBetween('revenue_date', [$range->from, $range->to])
            ->selectRaw('channel, COUNT(*) AS orders_count, SUM('.ReportSql::NET_REVENUE.') AS net, SUM(shipping_fee) AS shipping, SUM(cost_total) AS cogs')
            ->groupBy('channel')
            ->get();

        $net = $online = $pos = $ship = $cogs = '0';
        $count = 0;
        foreach ($rows as $row) {
            $net = bcadd($net, (string) $row->net, 2);
            $ship = bcadd($ship, (string) $row->shipping, 2);
            $cogs = bcadd($cogs, (string) $row->cogs, 2);
            $count += (int) $row->orders_count;
            if ($row->channel === 'ONLINE') {
                $online = (string) $row->net;
            } elseif ($row->channel === 'POS') {
                $pos = (string) $row->net;
            }
        }
        $profit = bcsub($net, $cogs, 2);

        $cash = DB::table('payments')
            ->where('status', 'SUCCEEDED')
            ->whereBetween('business_date', [$range->from, $range->to])
            ->selectRaw(
                "COALESCE(SUM(CASE WHEN direction = 'IN' AND purpose = 'ORDER_PAYMENT' THEN amount ELSE 0 END), 0) AS sales,
                 COALESCE(SUM(CASE WHEN direction = 'IN' AND purpose = 'DEBT_REPAYMENT' THEN amount ELSE 0 END), 0) AS debt,
                 COALESCE(SUM(CASE WHEN direction = 'OUT' THEN amount ELSE 0 END), 0) AS refunds"
            )
            ->first();

        $sales = (string) ($cash->sales ?? '0');
        $debt = (string) ($cash->debt ?? '0');
        $refunds = (string) ($cash->refunds ?? '0');

        return [
            'net_revenue' => bcadd($net, '0', 2),
            'online_revenue' => bcadd($online, '0', 2),
            'pos_revenue' => bcadd($pos, '0', 2),
            'shipping_income' => $ship,
            'cogs' => $cogs,
            'gross_profit' => $profit,
            'margin_percent' => ReportSql::percent($profit, $net),
            'completed_orders' => $count,
            'collected_sales' => bcadd($sales, '0', 2),
            'collected_debt' => bcadd($debt, '0', 2),
            'refunds_paid' => bcadd($refunds, '0', 2),
            'net_collected' => bcsub(bcadd($sales, $debt, 2), $refunds, 2),
        ];
    }

    /**
     * @return array{outstanding_debt: string, debtors: int}
     */
    private function debt(): array
    {
        $row = DB::table('customer_credit_accounts')
            ->where('balance', '>', 0)
            ->selectRaw('COALESCE(SUM(balance), 0) AS total, COUNT(*) AS debtors')
            ->first();

        return [
            'outstanding_debt' => bcadd((string) ($row->total ?? '0'), '0', 2),
            'debtors' => (int) ($row->debtors ?? 0),
        ];
    }

    /**
     * @return array{placed: int, cancelled: int, online: int, pos: int}
     */
    private function orders(DateRange $range): array
    {
        $row = DB::table('orders')
            ->where('ordered_at', '>=', $range->utcStart())
            ->where('ordered_at', '<', $range->utcEnd())
            ->selectRaw(
                "COALESCE(SUM(CASE WHEN status <> 'CANCELLED' THEN 1 ELSE 0 END), 0) AS placed,
                 COALESCE(SUM(CASE WHEN status = 'CANCELLED' THEN 1 ELSE 0 END), 0) AS cancelled,
                 COALESCE(SUM(CASE WHEN status <> 'CANCELLED' AND channel = 'ONLINE' THEN 1 ELSE 0 END), 0) AS online,
                 COALESCE(SUM(CASE WHEN status <> 'CANCELLED' AND channel = 'POS' THEN 1 ELSE 0 END), 0) AS pos"
            )
            ->first();

        return [
            'placed' => (int) ($row->placed ?? 0),
            'cancelled' => (int) ($row->cancelled ?? 0),
            'online' => (int) ($row->online ?? 0),
            'pos' => (int) ($row->pos ?? 0),
        ];
    }

    /**
     * @return array{total: int, new: int}
     */
    private function customers(DateRange $range): array
    {
        $row = DB::table('customers')
            ->where('is_walk_in', false)
            ->whereNull('deleted_at')
            ->selectRaw('COUNT(*) AS total, COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN 1 ELSE 0 END), 0) AS fresh', [
                $range->utcStart()->toDateTimeString(),
                $range->utcEnd()->toDateTimeString(),
            ])
            ->first();

        return ['total' => (int) ($row->total ?? 0), 'new' => (int) ($row->fresh ?? 0)];
    }

    /**
     * @return array{low_stock: int, expired: int, expiring: int, threshold: int, warning_days: int}
     */
    private function stock(): array
    {
        $threshold = $this->settings->int('inventory.low_stock_threshold', 10);
        $days = $this->settings->int('inventory.near_expiry_warning_days', 30);
        $today = $this->time->businessDate();
        $until = CarbonImmutable::parse($today)->addDays($days)->toDateString();

        $low = DB::table('inventory_stocks')
            ->join('product_variant_units', 'product_variant_units.id', '=', 'inventory_stocks.product_variant_unit_id')
            ->where('product_variant_units.is_active', true)
            ->where('inventory_stocks.available_quantity', '<=', $threshold)
            ->count();

        $expiry = DB::table('inventory_batch_balances AS b')
            ->join('inventory_batches AS ib', 'ib.id', '=', 'b.inventory_batch_id')
            ->where('b.on_hand_quantity', '>', 0)
            ->whereNotNull('ib.expires_on')
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN ib.expires_on < ? THEN 1 ELSE 0 END), 0) AS expired,
                 COALESCE(SUM(CASE WHEN ib.expires_on >= ? AND ib.expires_on <= ? THEN 1 ELSE 0 END), 0) AS expiring',
                [$today, $today, $until],
            )
            ->first();

        return [
            'low_stock' => $low,
            'expired' => (int) ($expiry->expired ?? 0),
            'expiring' => (int) ($expiry->expiring ?? 0),
            'threshold' => $threshold,
            'warning_days' => $days,
        ];
    }

    /**
     * @return list<array{date: string, revenue: string, profit: string}>
     */
    private function revenueSeries(DateRange $range): array
    {
        $net = ReportSql::NET_REVENUE;

        return DB::table('orders')
            ->where('status', '<>', 'CANCELLED')
            ->whereBetween('revenue_date', [$range->from, $range->to])
            ->selectRaw("revenue_date AS day, SUM({$net}) AS revenue, SUM({$net} - cost_total) AS profit")
            ->groupBy('revenue_date')
            ->orderBy('revenue_date')
            ->get()
            ->map(fn (object $r): array => [
                'date' => (string) $r->day,
                'revenue' => (string) $r->revenue,
                'profit' => (string) $r->profit,
            ])
            ->all();
    }

    /**
     * Net money by payment method (in minus refunds) for the period.
     *
     * @return list<array{label: string, value: string}>
     */
    private function paymentMethods(DateRange $range): array
    {
        return DB::table('payments')
            ->where('status', 'SUCCEEDED')
            ->whereBetween('business_date', [$range->from, $range->to])
            ->selectRaw("payment_method_code AS method, SUM(CASE WHEN direction = 'IN' THEN amount ELSE -amount END) AS total")
            ->groupBy('payment_method_code')
            ->orderByDesc('total')
            ->get()
            ->map(fn (object $r): array => ['label' => (string) $r->method, 'value' => (string) $r->total])
            ->all();
    }

    /**
     * @return list<array{label: string, quantity: int, revenue: string}>
     */
    private function topProducts(DateRange $range): array
    {
        return DB::table('order_items AS oi')
            ->join('orders AS o', 'o.id', '=', 'oi.order_id')
            ->where('o.status', '<>', 'CANCELLED')
            ->whereBetween('o.revenue_date', [$range->from, $range->to])
            ->selectRaw('MAX(oi.product_name) AS product, MAX(oi.unit_name) AS unit, SUM(oi.quantity) AS qty, SUM(oi.net_amount) AS revenue')
            ->groupBy('oi.product_variant_unit_id')
            ->orderByDesc('revenue')
            ->limit(5)
            ->get()
            ->map(fn (object $r): array => [
                'label' => $r->product.' ('.$r->unit.')',
                'quantity' => (int) $r->qty,
                'revenue' => (string) $r->revenue,
            ])
            ->all();
    }
}
