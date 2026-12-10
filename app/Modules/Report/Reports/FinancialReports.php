<?php

declare(strict_types=1);

namespace App\Modules\Report\Reports;

use App\Modules\Report\Services\ReportSql;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Financial report definitions (docs/financial-calculations.md).
 *
 * Revenue, COGS and profit come only from order snapshots (orders, order_items) of orders that
 * reached hand-over (revenue_date set) and are not cancelled. Product cost is never read from the
 * catalogue. Debt repayments are cash collected, never revenue.
 */
final class FinancialReports
{
    private const PERMISSION = 'report.financial';

    public function __construct(private readonly BusinessTime $time) {}

    /**
     * @return list<ReportDefinition>
     */
    public function all(): array
    {
        $net = ReportSql::NET_REVENUE;
        $margin = "ROUND(CASE WHEN SUM({$net}) = 0 THEN 0 ELSE SUM({$net} - orders.cost_total) * 100 / SUM({$net}) END, 2)";
        $itemMargin = 'ROUND(CASE WHEN SUM(oi.net_amount) = 0 THEN 0 ELSE SUM(oi.net_amount - oi.cost_total) * 100 / SUM(oi.net_amount) END, 2)';

        $revenueColumns = fn (string $first, string $firstLabel, string $firstType = 'text'): array => [
            ['key' => $first, 'label' => $firstLabel, 'type' => $firstType],
            ['key' => 'orders_count', 'label' => 'Số đơn', 'type' => 'int'],
            ['key' => 'net_revenue', 'label' => 'Doanh thu thuần', 'type' => 'money'],
            ['key' => 'cogs', 'label' => 'Giá vốn', 'type' => 'money'],
            ['key' => 'gross_profit', 'label' => 'Lợi nhuận gộp', 'type' => 'money'],
            ['key' => 'margin', 'label' => 'Biên LN (%)', 'type' => 'percent'],
        ];

        return [
            new ReportDefinition(
                key: 'revenue',
                title: 'Doanh thu theo ngày',
                description: 'Doanh thu thuần ghi nhận khi bàn giao hàng (ngày hạch toán), không phụ thuộc đã thu tiền hay chưa. Phí giao hàng tách riêng.',
                group: 'financial',
                permission: self::PERMISSION,
                columns: [
                    ['key' => 'day', 'label' => 'Ngày', 'type' => 'date'],
                    ['key' => 'orders_count', 'label' => 'Số đơn', 'type' => 'int'],
                    ['key' => 'gross_sales', 'label' => 'Doanh số gộp', 'type' => 'money'],
                    ['key' => 'discounts', 'label' => 'Giảm giá', 'type' => 'money'],
                    ['key' => 'returned', 'label' => 'Trả hàng', 'type' => 'money'],
                    ['key' => 'net_revenue', 'label' => 'Doanh thu thuần', 'type' => 'money'],
                    ['key' => 'shipping_income', 'label' => 'Thu phí giao hàng', 'type' => 'money'],
                ],
                query: fn (ReportFilters $f): Builder => $this->orders($f)
                    ->selectRaw("orders.revenue_date AS day, COUNT(*) AS orders_count, SUM(orders.items_subtotal) AS gross_sales,
                        SUM(orders.items_discount_total + orders.order_discount_amount) AS discounts,
                        SUM(orders.returned_amount) AS returned, SUM({$net}) AS net_revenue, SUM(orders.shipping_fee) AS shipping_income")
                    ->groupBy('orders.revenue_date')
                    ->orderByDesc('orders.revenue_date'),
                filters: ['range', 'channel'],
                sum: ['orders_count', 'gross_sales', 'discounts', 'returned', 'net_revenue', 'shipping_income'],
                note: 'Đơn đã hủy không được tính. Trả hàng hiện lấy từ orders.returned_amount tại ngày hạch toán của đơn (chưa có chứng từ trả hàng riêng).',
            ),
            new ReportDefinition(
                key: 'gross-profit',
                title: 'Lợi nhuận gộp theo ngày',
                description: 'Lợi nhuận gộp = doanh thu thuần − giá vốn. Giá vốn là giá vốn thực của lô đã xuất, lưu trên đơn hàng; không dùng giá vốn hiện tại của sản phẩm.',
                group: 'financial',
                permission: self::PERMISSION,
                columns: $revenueColumns('day', 'Ngày', 'date'),
                query: fn (ReportFilters $f): Builder => $this->orders($f)
                    ->selectRaw("orders.revenue_date AS day, COUNT(*) AS orders_count, SUM({$net}) AS net_revenue,
                        SUM(orders.cost_total) AS cogs, SUM({$net} - orders.cost_total) AS gross_profit, {$margin} AS margin")
                    ->groupBy('orders.revenue_date')
                    ->orderByDesc('orders.revenue_date'),
                filters: ['range', 'channel'],
                sum: ['orders_count', 'net_revenue', 'cogs', 'gross_profit'],
                percentOf: ['margin' => ['gross_profit', 'net_revenue']],
            ),
            new ReportDefinition(
                key: 'cogs',
                title: 'Giá vốn hàng bán theo đơn',
                description: 'Giá vốn của từng đơn đã bàn giao, lấy từ bản ghi phân bổ lô (order_item_allocations) tại thời điểm xuất kho.',
                group: 'financial',
                permission: self::PERMISSION,
                columns: [
                    ['key' => 'code', 'label' => 'Mã đơn', 'type' => 'text'],
                    ['key' => 'day', 'label' => 'Ngày', 'type' => 'date'],
                    ['key' => 'channel', 'label' => 'Kênh', 'type' => 'text'],
                    ['key' => 'customer_name', 'label' => 'Khách hàng', 'type' => 'text'],
                    ['key' => 'net_revenue', 'label' => 'Doanh thu thuần', 'type' => 'money'],
                    ['key' => 'cogs', 'label' => 'Giá vốn', 'type' => 'money'],
                    ['key' => 'gross_profit', 'label' => 'Lợi nhuận gộp', 'type' => 'money'],
                ],
                query: fn (ReportFilters $f): Builder => $this->orders($f)
                    ->selectRaw("orders.code AS code, orders.revenue_date AS day, orders.channel AS channel, orders.customer_name AS customer_name,
                        ({$net}) AS net_revenue, orders.cost_total AS cogs, ({$net} - orders.cost_total) AS gross_profit")
                    ->orderByDesc('orders.revenue_date')->orderByDesc('orders.id'),
                filters: ['range', 'channel'],
                sum: ['net_revenue', 'cogs', 'gross_profit'],
            ),
            new ReportDefinition(
                key: 'payments',
                title: 'Thanh toán (tiền thực thu)',
                description: 'Tiền thực thu theo ngày và phương thức. Thu nợ được tách riêng khỏi thu bán hàng và không phải doanh thu.',
                group: 'financial',
                permission: self::PERMISSION,
                columns: [
                    ['key' => 'day', 'label' => 'Ngày', 'type' => 'date'],
                    ['key' => 'method', 'label' => 'Phương thức', 'type' => 'text'],
                    ['key' => 'sales_in', 'label' => 'Thu bán hàng', 'type' => 'money'],
                    ['key' => 'debt_in', 'label' => 'Thu nợ', 'type' => 'money'],
                    ['key' => 'refunds_out', 'label' => 'Chi hoàn tiền', 'type' => 'money'],
                    ['key' => 'net_cash', 'label' => 'Thực thu ròng', 'type' => 'money'],
                ],
                query: function (ReportFilters $f): Builder {
                    return DB::table('payments')
                        ->where('payments.status', 'SUCCEEDED')
                        ->whereBetween('payments.business_date', [$f->range->from, $f->range->to])
                        ->when($f->method !== null, fn (Builder $q) => $q->where('payments.payment_method_code', $f->method))
                        ->selectRaw("payments.business_date AS day, payments.payment_method_code AS method,
                            SUM(CASE WHEN payments.direction = 'IN' AND payments.purpose = 'ORDER_PAYMENT' THEN payments.amount ELSE 0 END) AS sales_in,
                            SUM(CASE WHEN payments.direction = 'IN' AND payments.purpose = 'DEBT_REPAYMENT' THEN payments.amount ELSE 0 END) AS debt_in,
                            SUM(CASE WHEN payments.direction = 'OUT' THEN payments.amount ELSE 0 END) AS refunds_out,
                            SUM(CASE WHEN payments.direction = 'IN' THEN payments.amount ELSE -payments.amount END) AS net_cash")
                        ->groupBy('payments.business_date', 'payments.payment_method_code')
                        ->orderByDesc('payments.business_date')->orderBy('payments.payment_method_code');
                },
                filters: ['range', 'method'],
                sum: ['sales_in', 'debt_in', 'refunds_out', 'net_cash'],
            ),
            new ReportDefinition(
                key: 'debt',
                title: 'Công nợ khách hàng',
                description: 'Công nợ phải thu tại thời điểm hiện tại, phân tuổi nợ theo ngày phát sinh. Khoảng ngày chỉ áp dụng cho phần tổng hợp phát sinh trong kỳ.',
                group: 'financial',
                permission: self::PERMISSION,
                columns: [
                    ['key' => 'code', 'label' => 'Mã KH', 'type' => 'text'],
                    ['key' => 'name', 'label' => 'Khách hàng', 'type' => 'text'],
                    ['key' => 'phone', 'label' => 'Điện thoại', 'type' => 'text', 'sensitive' => true],
                    ['key' => 'open_items', 'label' => 'Khoản nợ mở', 'type' => 'int'],
                    ['key' => 'oldest', 'label' => 'Nợ cũ nhất', 'type' => 'date'],
                    ['key' => 'age_0_30', 'label' => '0–30 ngày', 'type' => 'money'],
                    ['key' => 'age_31_60', 'label' => '31–60 ngày', 'type' => 'money'],
                    ['key' => 'age_61_90', 'label' => '61–90 ngày', 'type' => 'money'],
                    ['key' => 'age_over_90', 'label' => '> 90 ngày', 'type' => 'money'],
                    ['key' => 'balance', 'label' => 'Tổng nợ', 'type' => 'money'],
                ],
                query: function (ReportFilters $f): Builder {
                    $now = $this->time->now()->toDateTimeString();

                    return DB::table('customer_credit_accounts AS a')
                        ->join('customers AS c', 'c.id', '=', 'a.customer_id')
                        ->leftJoin('customer_debts AS d', fn ($j) => $j->on('d.credit_account_id', '=', 'a.id')->where('d.status', '=', 'OPEN'))
                        ->where('a.balance', '>', 0)
                        ->when($f->q !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                            ->where('c.name', 'like', '%'.$this->escapeLike((string) $f->q).'%')
                            ->orWhere('c.code', 'like', '%'.$this->escapeLike((string) $f->q).'%')))
                        ->selectRaw(
                            'c.code AS code, c.name AS name, c.phone AS phone, COUNT(d.id) AS open_items, MIN(d.opened_at) AS oldest,
                             COALESCE(SUM(CASE WHEN DATEDIFF(?, d.opened_at) <= 30 THEN d.outstanding_amount ELSE 0 END), 0) AS age_0_30,
                             COALESCE(SUM(CASE WHEN DATEDIFF(?, d.opened_at) BETWEEN 31 AND 60 THEN d.outstanding_amount ELSE 0 END), 0) AS age_31_60,
                             COALESCE(SUM(CASE WHEN DATEDIFF(?, d.opened_at) BETWEEN 61 AND 90 THEN d.outstanding_amount ELSE 0 END), 0) AS age_61_90,
                             COALESCE(SUM(CASE WHEN DATEDIFF(?, d.opened_at) > 90 THEN d.outstanding_amount ELSE 0 END), 0) AS age_over_90,
                             a.balance AS balance',
                            [$now, $now, $now, $now],
                        )
                        ->groupBy('a.id', 'c.code', 'c.name', 'c.phone', 'a.balance')
                        ->orderByDesc('a.balance')->orderBy('c.code');
                },
                filters: ['range', 'q'],
                sum: ['open_items', 'age_0_30', 'age_31_60', 'age_61_90', 'age_over_90', 'balance'],
                extra: function (ReportFilters $f): array {
                    $row = DB::table('credit_transactions')
                        ->where('occurred_at', '>=', $f->range->utcStart())
                        ->where('occurred_at', '<', $f->range->utcEnd())
                        ->selectRaw("COALESCE(SUM(CASE WHEN type = 'DEBIT' THEN amount ELSE 0 END), 0) AS new_debt,
                            COALESCE(-SUM(CASE WHEN type = 'CREDIT' THEN amount ELSE 0 END), 0) AS collected,
                            COALESCE(-SUM(CASE WHEN type = 'WRITE_OFF' THEN amount ELSE 0 END), 0) AS written_off")
                        ->first();

                    return [
                        'Nợ phát sinh trong kỳ' => (string) ($row->new_debt ?? '0'),
                        'Đã thu nợ trong kỳ' => (string) ($row->collected ?? '0'),
                        'Xóa nợ trong kỳ' => (string) ($row->written_off ?? '0'),
                    ];
                },
            ),
            new ReportDefinition(
                key: 'refunds',
                title: 'Hoàn tiền',
                description: 'Các nghĩa vụ hoàn tiền (hủy đơn, trả hàng, thu thừa) và số đã chi trả, theo ngày tạo.',
                group: 'financial',
                permission: self::PERMISSION,
                columns: [
                    ['key' => 'code', 'label' => 'Mã hoàn tiền', 'type' => 'text'],
                    ['key' => 'order_code', 'label' => 'Đơn hàng', 'type' => 'text'],
                    ['key' => 'customer_name', 'label' => 'Khách hàng', 'type' => 'text'],
                    ['key' => 'reason_type', 'label' => 'Lý do', 'type' => 'text'],
                    ['key' => 'status', 'label' => 'Trạng thái', 'type' => 'text'],
                    ['key' => 'amount', 'label' => 'Phải hoàn', 'type' => 'money'],
                    ['key' => 'refunded_amount', 'label' => 'Đã hoàn', 'type' => 'money'],
                    ['key' => 'remaining', 'label' => 'Còn lại', 'type' => 'money'],
                    ['key' => 'created_at', 'label' => 'Ngày tạo', 'type' => 'datetime'],
                ],
                query: fn (ReportFilters $f): Builder => DB::table('refunds AS r')
                    ->join('orders', 'orders.id', '=', 'r.order_id')
                    ->where('r.created_at', '>=', $f->range->utcStart())
                    ->where('r.created_at', '<', $f->range->utcEnd())
                    ->when($f->status !== null, fn (Builder $q) => $q->where('r.status', $f->status))
                    ->selectRaw('r.code AS code, orders.code AS order_code, orders.customer_name AS customer_name, r.reason_type AS reason_type,
                        r.status AS status, r.amount AS amount, r.refunded_amount AS refunded_amount,
                        (r.amount - r.refunded_amount) AS remaining, r.created_at AS created_at')
                    ->orderByDesc('r.created_at')->orderByDesc('r.id'),
                filters: ['range', 'status'],
                sum: ['amount', 'refunded_amount', 'remaining'],
            ),
            new ReportDefinition(
                key: 'product-sales',
                title: 'Doanh số theo sản phẩm',
                description: 'Số lượng, doanh thu thuần, giá vốn và lợi nhuận gộp theo từng đơn vị bán, từ dòng đơn hàng đã bàn giao.',
                group: 'financial',
                permission: self::PERMISSION,
                columns: [
                    ['key' => 'product', 'label' => 'Sản phẩm', 'type' => 'text'],
                    ['key' => 'sku', 'label' => 'SKU', 'type' => 'text'],
                    ['key' => 'unit', 'label' => 'Đơn vị', 'type' => 'text'],
                    ['key' => 'quantity', 'label' => 'Số lượng', 'type' => 'int'],
                    ['key' => 'net_revenue', 'label' => 'Doanh thu thuần', 'type' => 'money'],
                    ['key' => 'cogs', 'label' => 'Giá vốn', 'type' => 'money'],
                    ['key' => 'gross_profit', 'label' => 'Lợi nhuận gộp', 'type' => 'money'],
                    ['key' => 'margin', 'label' => 'Biên LN (%)', 'type' => 'percent'],
                ],
                query: fn (ReportFilters $f): Builder => $this->items($f)
                    ->selectRaw("MAX(oi.product_name) AS product, MAX(oi.sku) AS sku, MAX(oi.unit_name) AS unit, SUM(oi.quantity) AS quantity,
                        SUM(oi.net_amount) AS net_revenue, SUM(oi.cost_total) AS cogs, SUM(oi.net_amount - oi.cost_total) AS gross_profit, {$itemMargin} AS margin")
                    ->groupBy('oi.product_variant_unit_id')
                    ->orderByDesc('net_revenue')->orderBy('oi.product_variant_unit_id'),
                filters: ['range', 'channel', 'q'],
                sum: ['quantity', 'net_revenue', 'cogs', 'gross_profit'],
                percentOf: ['margin' => ['gross_profit', 'net_revenue']],
                note: 'Dòng hàng không chứa trả hàng cấp đơn (orders.returned_amount).',
            ),
            new ReportDefinition(
                key: 'category-sales',
                title: 'Doanh số theo danh mục',
                description: 'Doanh thu thuần, giá vốn và lợi nhuận gộp theo danh mục hiện tại của sản phẩm.',
                group: 'financial',
                permission: self::PERMISSION,
                columns: [
                    ['key' => 'category', 'label' => 'Danh mục', 'type' => 'text'],
                    ['key' => 'quantity', 'label' => 'Số lượng', 'type' => 'int'],
                    ['key' => 'net_revenue', 'label' => 'Doanh thu thuần', 'type' => 'money'],
                    ['key' => 'cogs', 'label' => 'Giá vốn', 'type' => 'money'],
                    ['key' => 'gross_profit', 'label' => 'Lợi nhuận gộp', 'type' => 'money'],
                    ['key' => 'margin', 'label' => 'Biên LN (%)', 'type' => 'percent'],
                ],
                query: fn (ReportFilters $f): Builder => $this->items($f)
                    ->join('products AS p', 'p.id', '=', 'oi.product_id')
                    ->join('categories AS c', 'c.id', '=', 'p.category_id')
                    ->selectRaw("MAX(c.name) AS category, SUM(oi.quantity) AS quantity, SUM(oi.net_amount) AS net_revenue,
                        SUM(oi.cost_total) AS cogs, SUM(oi.net_amount - oi.cost_total) AS gross_profit, {$itemMargin} AS margin")
                    ->groupBy('c.id')
                    ->orderByDesc('net_revenue')->orderBy('c.id'),
                filters: ['range', 'channel'],
                sum: ['quantity', 'net_revenue', 'cogs', 'gross_profit'],
                percentOf: ['margin' => ['gross_profit', 'net_revenue']],
                note: 'Danh mục là danh mục hiện tại của sản phẩm (đơn hàng không lưu snapshot danh mục).',
            ),
            new ReportDefinition(
                key: 'customer-groups',
                title: 'Doanh thu theo nhóm khách hàng',
                description: 'Theo nhóm khách hàng tại thời điểm đặt đơn (snapshot trên đơn).',
                group: 'financial',
                permission: self::PERMISSION,
                columns: $revenueColumns('customer_group', 'Nhóm khách hàng'),
                query: fn (ReportFilters $f): Builder => $this->orders($f)
                    ->selectRaw("MAX(orders.customer_group_name) AS customer_group, COUNT(*) AS orders_count, SUM({$net}) AS net_revenue,
                        SUM(orders.cost_total) AS cogs, SUM({$net} - orders.cost_total) AS gross_profit, {$margin} AS margin")
                    ->groupBy('orders.customer_group_code')
                    ->orderByDesc('net_revenue'),
                filters: ['range', 'channel'],
                sum: ['orders_count', 'net_revenue', 'cogs', 'gross_profit'],
                percentOf: ['margin' => ['gross_profit', 'net_revenue']],
            ),
            new ReportDefinition(
                key: 'channels',
                title: 'Online so với POS',
                description: 'So sánh hai kênh bán hàng trên cùng một lõi đơn hàng.',
                group: 'financial',
                permission: self::PERMISSION,
                columns: $revenueColumns('channel', 'Kênh'),
                query: fn (ReportFilters $f): Builder => $this->orders($f)
                    ->selectRaw("orders.channel AS channel, COUNT(*) AS orders_count, SUM({$net}) AS net_revenue,
                        SUM(orders.cost_total) AS cogs, SUM({$net} - orders.cost_total) AS gross_profit, {$margin} AS margin")
                    ->groupBy('orders.channel')
                    ->orderBy('orders.channel'),
                filters: ['range'],
                sum: ['orders_count', 'net_revenue', 'cogs', 'gross_profit'],
                percentOf: ['margin' => ['gross_profit', 'net_revenue']],
            ),
        ];
    }

    /** Orders recognised as revenue in the period: handed over, not cancelled. */
    private function orders(ReportFilters $f): Builder
    {
        return DB::table('orders')
            ->where('orders.status', '<>', 'CANCELLED')
            ->whereBetween('orders.revenue_date', [$f->range->from, $f->range->to])
            ->when($f->channel !== null, fn (Builder $q) => $q->where('orders.channel', $f->channel));
    }

    /** Order lines of those orders. */
    private function items(ReportFilters $f): Builder
    {
        return DB::table('order_items AS oi')
            ->join('orders', 'orders.id', '=', 'oi.order_id')
            ->where('orders.status', '<>', 'CANCELLED')
            ->whereBetween('orders.revenue_date', [$f->range->from, $f->range->to])
            ->when($f->channel !== null, fn (Builder $q) => $q->where('orders.channel', $f->channel))
            ->when($f->q !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('oi.product_name', 'like', '%'.$this->escapeLike((string) $f->q).'%')
                ->orWhere('oi.sku', 'like', '%'.$this->escapeLike((string) $f->q).'%')));
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
