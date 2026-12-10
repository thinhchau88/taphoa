<?php

declare(strict_types=1);

namespace App\Modules\Report\DTOs;

/**
 * Dashboard figures. A section is null when the viewer lacks the permission for it.
 * Amounts are decimal strings in đồng.
 */
final readonly class DashboardData
{
    /**
     * @param  array{net_revenue: string, online_revenue: string, pos_revenue: string, shipping_income: string, cogs: string, gross_profit: string, margin_percent: string, completed_orders: int, collected_sales: string, collected_debt: string, refunds_paid: string, net_collected: string}|null  $financial
     * @param  array{outstanding_debt: string, debtors: int}|null  $debt
     * @param  array{placed: int, cancelled: int, online: int, pos: int}|null  $orders
     * @param  array{total: int, new: int}|null  $customers
     * @param  array{low_stock: int, expired: int, expiring: int, threshold: int, warning_days: int}|null  $stock
     * @param  list<array{date: string, revenue: string, profit: string}>  $revenueSeries
     * @param  list<array{label: string, value: string}>  $paymentMethods
     * @param  list<array{label: string, quantity: int, revenue: string}>  $topProducts
     */
    public function __construct(
        public DateRange $range,
        public ?array $financial,
        public ?array $debt,
        public ?array $orders,
        public ?array $customers,
        public ?array $stock,
        public array $revenueSeries,
        public array $paymentMethods,
        public array $topProducts,
    ) {}
}
