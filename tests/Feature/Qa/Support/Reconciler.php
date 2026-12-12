<?php

declare(strict_types=1);

namespace Tests\Feature\Qa\Support;

use Illuminate\Support\Facades\DB;

/**
 * Whole-database reconciliation (docs/financial-calculations.md §13, docs/inventory-lifecycle.md §18).
 *
 * Every check is one SQL statement that must return no rows; each returned row is a violation.
 * It reads only stored data, so it can run after any scenario (and from the concurrency workers'
 * parent process) without knowing what the scenario did.
 */
final class Reconciler
{
    /**
     * @return list<string> human-readable violations; empty when everything reconciles
     */
    public static function violations(?string $connection = null): array
    {
        $db = DB::connection($connection);
        $found = [];

        foreach (self::checks() as $name => $sql) {
            foreach ($db->select($sql) as $row) {
                $found[] = $name.': '.json_encode($row, JSON_UNESCAPED_UNICODE);
            }
        }

        return $found;
    }

    /**
     * @return array<string, string>
     */
    public static function checks(): array
    {
        return [
            // ---- inventory (docs/inventory-lifecycle.md §18) --------------------------------------------
            'balance = sum of ledger' => '
                SELECT b.id, b.on_hand_quantity, b.reserved_quantity, b.total_cost,
                       COALESCE(SUM(t.on_hand_change),0) AS ledger_on_hand,
                       COALESCE(SUM(t.reserved_change),0) AS ledger_reserved,
                       COALESCE(SUM(t.cost_change),0) AS ledger_cost
                FROM inventory_batch_balances b
                LEFT JOIN inventory_transactions t ON t.inventory_batch_balance_id = b.id
                GROUP BY b.id, b.on_hand_quantity, b.reserved_quantity, b.total_cost
                HAVING b.on_hand_quantity <> ledger_on_hand
                    OR b.reserved_quantity <> ledger_reserved
                    OR b.total_cost <> ledger_cost',
            'ledger rows chain (after-values equal running totals)' => '
                SELECT t.id FROM inventory_transactions t
                JOIN (
                    SELECT inventory_batch_balance_id AS bid, MAX(id) AS last_id
                    FROM inventory_transactions GROUP BY inventory_batch_balance_id
                ) l ON l.last_id = t.id
                JOIN inventory_batch_balances b ON b.id = t.inventory_batch_balance_id
                WHERE t.on_hand_after <> b.on_hand_quantity
                   OR t.reserved_after <> b.reserved_quantity
                   OR t.total_cost_after <> b.total_cost',
            'reserved = sum of ACTIVE reservations (per batch balance)' => "
                SELECT b.id, b.reserved_quantity, COALESCE(SUM(r.quantity),0) AS active_reserved
                FROM inventory_batch_balances b
                LEFT JOIN inventory_reservations r ON r.inventory_batch_balance_id = b.id AND r.status = 'ACTIVE'
                GROUP BY b.id, b.reserved_quantity
                HAVING b.reserved_quantity <> active_reserved",
            'never negative / never over-reserved' => '
                SELECT id FROM inventory_batch_balances
                WHERE reserved_quantity > on_hand_quantity OR total_cost < 0
                   OR (on_hand_quantity = 0 AND total_cost <> 0)',
            'unit stock = sum of its batch balances' => '
                SELECT s.id, s.product_variant_unit_id, s.on_hand_quantity, s.reserved_quantity, s.total_cost,
                       COALESCE(SUM(b.on_hand_quantity),0) AS sum_on_hand,
                       COALESCE(SUM(b.reserved_quantity),0) AS sum_reserved,
                       COALESCE(SUM(b.total_cost),0) AS sum_cost
                FROM inventory_stocks s
                LEFT JOIN inventory_batch_balances b
                       ON b.product_variant_unit_id = s.product_variant_unit_id AND b.warehouse_id = s.warehouse_id
                GROUP BY s.id, s.product_variant_unit_id, s.on_hand_quantity, s.reserved_quantity, s.total_cost
                HAVING s.on_hand_quantity <> sum_on_hand
                    OR s.reserved_quantity <> sum_reserved
                    OR s.total_cost <> sum_cost',
            'every balance has a stock row' => '
                SELECT b.id FROM inventory_batch_balances b
                LEFT JOIN inventory_stocks s ON s.product_variant_unit_id = b.product_variant_unit_id AND s.warehouse_id = b.warehouse_id
                WHERE s.id IS NULL',
            'basis quantity change = unit change x factor' => '
                SELECT id FROM inventory_transactions
                WHERE type NOT IN (\'RESERVE\',\'RELEASE\') AND basis_quantity_change <> CAST(on_hand_change AS SIGNED) * CAST(conversion_factor AS SIGNED)',
            'conversion ledger sums to zero in basis and cost (per conversion)' => "
                SELECT c.id, c.code,
                       COALESCE(SUM(t.basis_quantity_change), 0) AS net_basis,
                       COALESCE(SUM(t.cost_change), 0) AS net_cost,
                       COUNT(t.id) AS tx_count
                FROM stock_conversions c
                LEFT JOIN inventory_transactions t
                       ON t.source_type = 'STOCK_CONVERSION' AND t.source_id = c.id
                GROUP BY c.id, c.code
                HAVING net_basis <> 0 OR net_cost <> 0 OR tx_count = 0",
            'conversion item cost and basis match ledger' => "
                SELECT i.id, i.stock_conversion_id, i.source_quantity, i.target_quantity, i.basis_quantity, i.cost_amount,
                       COALESCE(SUM(CASE WHEN t.type = 'CONVERT_OUT' THEN -t.on_hand_change ELSE 0 END), 0) AS out_qty,
                       COALESCE(SUM(CASE WHEN t.type = 'CONVERT_IN' THEN t.on_hand_change ELSE 0 END), 0) AS in_qty,
                       COALESCE(SUM(CASE WHEN t.type = 'CONVERT_OUT' THEN -t.cost_change ELSE 0 END), 0) AS out_cost,
                       COALESCE(SUM(CASE WHEN t.type = 'CONVERT_IN' THEN t.cost_change ELSE 0 END), 0) AS in_cost
                FROM stock_conversion_items i
                LEFT JOIN inventory_transactions t
                       ON t.source_type = 'STOCK_CONVERSION'
                      AND t.source_id = i.stock_conversion_id
                      AND t.source_line_id = i.id
                GROUP BY i.id, i.stock_conversion_id, i.source_quantity, i.target_quantity, i.basis_quantity, i.cost_amount
                HAVING out_qty <> i.source_quantity
                    OR in_qty <> i.target_quantity
                    OR out_cost <> i.cost_amount
                    OR in_cost <> i.cost_amount",

            // ---- orders and allocations (docs/financial-calculations.md §13 #4, #5) ----------------------
            'issued/returned order: sum(allocations) = line quantity' => "
                SELECT oi.id, oi.quantity, COALESCE(SUM(a.quantity),0) AS allocated
                FROM order_items oi
                JOIN orders o ON o.id = oi.order_id
                LEFT JOIN order_item_allocations a ON a.order_item_id = oi.id
                WHERE o.inventory_status IN ('ISSUED','RETURNED')
                GROUP BY oi.id, oi.quantity
                HAVING oi.quantity <> allocated",
            'not-issued order has no allocations and no cost' => "
                SELECT o.id FROM orders o
                LEFT JOIN order_items oi ON oi.order_id = o.id
                LEFT JOIN order_item_allocations a ON a.order_item_id = oi.id
                WHERE o.inventory_status IN ('RESERVED','RELEASED','NOT_ALLOCATED')
                GROUP BY o.id, o.cost_total
                HAVING COUNT(a.id) > 0 OR o.cost_total <> 0",
            'order_items.cost_total = sum(allocation total_cost)' => '
                SELECT oi.id, oi.cost_total, COALESCE(SUM(a.total_cost),0) AS allocated_cost
                FROM order_items oi
                LEFT JOIN order_item_allocations a ON a.order_item_id = oi.id
                GROUP BY oi.id, oi.cost_total
                HAVING oi.cost_total <> allocated_cost',
            'orders.cost_total = sum(allocation total_cost)' => '
                SELECT o.id, o.cost_total, COALESCE(SUM(a.total_cost),0) AS allocated_cost
                FROM orders o
                LEFT JOIN order_items oi ON oi.order_id = o.id
                LEFT JOIN order_item_allocations a ON a.order_item_id = oi.id
                GROUP BY o.id, o.cost_total
                HAVING o.cost_total <> allocated_cost',
            'allocation unit cost x quantity ~ total cost (4-decimal display value)' => '
                SELECT id FROM order_item_allocations
                WHERE ABS(unit_cost * quantity - total_cost) > quantity * 0.0001 + 0.5',
            'sale issue ledger cost = allocation cost (per order)' => "
                SELECT o.id, o.cost_total, COALESCE(x.issued,0) AS ledger_cost
                FROM orders o
                LEFT JOIN (
                    SELECT source_id AS order_id, -SUM(cost_change) AS issued
                    FROM inventory_transactions
                    WHERE source_type = 'ORDER' AND type = 'SALE_ISSUE'
                    GROUP BY source_id
                ) x ON x.order_id = o.id
                WHERE o.inventory_status IN ('ISSUED','RETURNED') AND o.cost_total <> COALESCE(x.issued,0)",
            'grand_total = subtotal - discounts - order discount + shipping' => '
                SELECT id FROM orders
                WHERE grand_total <> items_subtotal - items_discount_total - order_discount_amount + shipping_fee',
            'sum(allocated order discount) = order discount' => '
                SELECT o.id, o.order_discount_amount, COALESCE(SUM(oi.order_discount_allocated),0) AS allocated
                FROM orders o LEFT JOIN order_items oi ON oi.order_id = o.id
                GROUP BY o.id, o.order_discount_amount
                HAVING o.order_discount_amount <> allocated',
            'order items subtotal / discount / net add up' => '
                SELECT o.id FROM orders o
                JOIN (
                    SELECT order_id,
                           SUM(quantity * unit_price) AS gross,
                           SUM(discount_amount) AS disc,
                           SUM(net_amount) AS net
                    FROM order_items GROUP BY order_id
                ) i ON i.order_id = o.id
                WHERE o.items_subtotal <> i.gross
                   OR o.items_discount_total <> i.disc
                   OR o.grand_total - o.shipping_fee <> i.net',
            'line: line_total = qty x price - discount; net = line_total - allocated' => '
                SELECT id FROM order_items
                WHERE line_total <> quantity * unit_price - discount_amount
                   OR net_amount <> line_total - order_discount_allocated',

            // ---- payments (docs/financial-calculations.md §13 #2) ---------------------------------------
            'orders.paid_amount = succeeded IN payments + repayment allocations' => "
                SELECT o.id, o.paid_amount,
                       COALESCE(p.paid,0) AS payments_in,
                       COALESCE(r.repaid,0) AS repayments
                FROM orders o
                LEFT JOIN (
                    SELECT order_id, SUM(amount) AS paid FROM payments
                    WHERE direction = 'IN' AND purpose = 'ORDER_PAYMENT' AND status = 'SUCCEEDED'
                    GROUP BY order_id
                ) p ON p.order_id = o.id
                LEFT JOIN (
                    SELECT d.order_id, SUM(a.amount) AS repaid
                    FROM credit_allocations a
                    JOIN credit_transactions t ON t.id = a.credit_transaction_id
                    JOIN customer_debts d ON d.id = a.customer_debt_id
                    WHERE t.type = 'CREDIT'
                       OR (t.type = 'REVERSAL' AND EXISTS (
                            SELECT 1 FROM credit_transactions orig WHERE orig.id = t.reverses_transaction_id AND orig.type = 'CREDIT'))
                    GROUP BY d.order_id
                ) r ON r.order_id = o.id
                WHERE o.paid_amount <> COALESCE(p.paid,0) + COALESCE(r.repaid,0)",
            'orders.refunded_amount = succeeded OUT payments' => "
                SELECT o.id, o.refunded_amount, COALESCE(p.refunded,0) AS payments_out
                FROM orders o
                LEFT JOIN (
                    SELECT order_id, SUM(amount) AS refunded FROM payments
                    WHERE direction = 'OUT' AND status = 'SUCCEEDED' GROUP BY order_id
                ) p ON p.order_id = o.id
                WHERE o.refunded_amount <> COALESCE(p.refunded,0)",
            'refund obligations: refunded = succeeded payouts, never above amount' => "
                SELECT r.id, r.amount, r.refunded_amount, COALESCE(p.paid,0) AS payouts
                FROM refunds r
                LEFT JOIN (
                    SELECT refund_id, SUM(amount) AS paid FROM payments
                    WHERE direction = 'OUT' AND status = 'SUCCEEDED' GROUP BY refund_id
                ) p ON p.refund_id = r.id
                WHERE r.refunded_amount <> COALESCE(p.paid,0) OR r.refunded_amount > r.amount",
            'payment_status follows the §8 table' => "
                SELECT id, payment_status, paid_amount, refunded_amount, grand_total, returned_amount
                FROM orders
                WHERE payment_status <> 'FAILED' AND payment_status <> (
                    CASE
                        WHEN refunded_amount > 0 AND refunded_amount >= paid_amount THEN 'REFUNDED'
                        WHEN refunded_amount > 0 THEN 'PARTIALLY_REFUNDED'
                        WHEN paid_amount = 0 AND grand_total - returned_amount = 0 THEN 'PAID'
                        WHEN paid_amount = 0 THEN 'UNPAID'
                        WHEN paid_amount >= grand_total - returned_amount THEN 'PAID'
                        ELSE 'PARTIALLY_PAID'
                    END)",
            'never paid beyond what is due' => '
                SELECT id FROM orders WHERE paid_amount - refunded_amount > grand_total - returned_amount',

            // ---- credit (docs/financial-calculations.md §13 #3) ------------------------------------------
            'credit balance = sum of ledger' => '
                SELECT a.id, a.balance, COALESCE(SUM(t.amount),0) AS ledger
                FROM customer_credit_accounts a
                LEFT JOIN credit_transactions t ON t.credit_account_id = a.id
                GROUP BY a.id, a.balance
                HAVING a.balance <> ledger',
            'credit balance = sum of OPEN debt outstanding' => "
                SELECT a.id, a.balance, COALESCE(SUM(d.outstanding_amount),0) AS open_debt
                FROM customer_credit_accounts a
                LEFT JOIN customer_debts d ON d.credit_account_id = a.id AND d.status = 'OPEN'
                GROUP BY a.id, a.balance
                HAVING a.balance <> open_debt",
            'credit ledger chain: balance_after = running sum' => '
                SELECT t.id FROM credit_transactions t
                WHERE t.balance_after <> (
                    SELECT SUM(x.amount) FROM credit_transactions x
                    WHERE x.credit_account_id = t.credit_account_id AND x.sequence_no <= t.sequence_no)',
            'debt settled = sum of its allocations' => '
                SELECT d.id, d.settled_amount, COALESCE(SUM(a.amount),0) AS allocated
                FROM customer_debts d
                LEFT JOIN credit_allocations a ON a.customer_debt_id = d.id
                GROUP BY d.id, d.settled_amount
                HAVING d.settled_amount <> allocated',
            'order credit_amount = its debt original amount' => '
                SELECT o.id, o.credit_amount, d.original_amount
                FROM orders o JOIN customer_debts d ON d.order_id = o.id
                WHERE o.credit_amount <> d.original_amount',
            'cancelled order carries no open receivable' => "
                SELECT o.id, d.outstanding_amount
                FROM orders o JOIN customer_debts d ON d.order_id = o.id
                WHERE o.status = 'CANCELLED' AND d.status = 'OPEN'",
            'revenue date only on non-cancelled completed orders' => "
                SELECT id FROM orders
                WHERE (status = 'COMPLETED' AND revenue_date IS NULL)
                   OR (status NOT IN ('COMPLETED','CANCELLED') AND revenue_date IS NOT NULL)",
        ];
    }
}
