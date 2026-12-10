<?php

declare(strict_types=1);

namespace App\Modules\Report\Services;

/** SQL fragments shared by the dashboard and the reports, so every figure uses one definition. */
final class ReportSql
{
    /**
     * Net merchandise revenue of an order (docs/financial-calculations.md §3):
     * gross sales − line discounts − order discount − returns. Shipping is excluded.
     */
    public const NET_REVENUE = 'orders.items_subtotal - orders.items_discount_total - orders.order_discount_amount - orders.returned_amount';

    /** Percentage with two decimals; "0.00" when the base is zero. */
    public static function percent(string $part, string $whole): string
    {
        if (bccomp($whole, '0', 2) === 0) {
            return '0.00';
        }

        return bcdiv(bcmul($part, '100', 6), $whole, 2);
    }
}
