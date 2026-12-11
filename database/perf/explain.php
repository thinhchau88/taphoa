<?php

/**
 * EXPLAIN + timing of the hot-path statements that are not reachable through a plain GET page
 * (barcode scan, price resolution, FEFO candidate selection, repayment allocation, callback and
 * idempotency lookups) plus the list/search/report statements listed in docs/database-indexes.md.
 *
 *   DB_DATABASE=taphoa_perf php database/perf/explain.php [repeats=9] [label]
 *
 * SQL here mirrors what the Eloquent code in app/Modules emits (checked against DB::listen output);
 * statements are read-only (no FOR UPDATE) so timings isolate index/plan quality, not lock waits.
 * Reports min / median / max of the repeats (first run is a discarded warm-up), the row count and
 * the plan (type / key / rows examined estimate / Extra).
 */

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = (string) DB::connection()->getDatabaseName();
if (! str_ends_with($database, '_perf')) {
    fwrite(STDERR, "Refusing to run against '{$database}': name must end in _perf.\n");
    exit(1);
}

$repeats = (int) ($argv[1] ?? 9);
$only = $argv[2] ?? '';
$today = gmdate('Y-m-d');
$now = gmdate('Y-m-d H:i:s');
$from = gmdate('Y-m-d', time() - 365 * 86400);
$month = gmdate('Y-m-d', time() - 30 * 86400);

$q = [
    'barcode scan' => ['select * from product_barcodes where barcode = ? limit 1', ['8930000004999']],
    'price resolution (price list item)' => ['select * from price_list_items where price_list_id = ? and product_variant_unit_id = ? and min_quantity <= ? and starts_at <= ? and (ends_at is null or ends_at > ?) order by min_quantity desc, starts_at desc, id desc limit 1', [2, 4999, 1, $now, $now]],
    'FEFO candidate balances' => ["select b.* from inventory_batch_balances b inner join inventory_batches ba on b.inventory_batch_id = ba.id where b.warehouse_id = 1 and b.product_variant_unit_id = ? and b.on_hand_quantity > b.reserved_quantity and ba.status = 'ACTIVE' and (ba.expires_on is null or ba.expires_on >= ?) order by case when ba.expires_on is null then 1 else 0 end asc, ba.expires_on asc, ba.received_at asc, ba.id asc", [4999, $today]],
    'stock state per unit (IN list of 24)' => ['select * from inventory_stocks where warehouse_id = 1 and product_variant_unit_id in ('.implode(',', range(4001, 4024)).')', []],
    'category listing (active products)' => ["select * from products where category_id in (3) and status = 'ACTIVE' and deleted_at is null order by is_featured desc, featured_sort_order asc, id desc", []],
    'customer order history' => ['select * from orders where customer_id = ? order by ordered_at desc limit 20', [1234]],
    'repayment allocation (open debts)' => ["select * from customer_debts where credit_account_id = ? and status = 'OPEN' order by opened_at, id", [77]],
    'gateway callback by merchant_ref' => ['select * from payment_gateway_transactions where merchant_ref = ? limit 1', ['NONE']],
    'idempotency key lookup' => ['select * from idempotency_keys where scope = ? and `key` = ? limit 1', ['sale', 'abc']],
    'admin orders default list' => ['select * from orders order by ordered_at desc, id desc limit 20', []],
    'admin orders count' => ['select count(*) as c from orders', []],
    'admin orders by code (exact)' => ['select * from orders where code = ?', ['DH00025000']],
    'admin orders search code LIKE %x%' => ['select * from orders where (code like ? or customer_name like ? or customer_phone like ?) order by ordered_at desc limit 20', ['%25000%', '%25000%', '%25000%']],
    'admin orders date range + status' => ["select * from orders where ordered_at >= ? and ordered_at <= ? and status = 'COMPLETED' order by ordered_at desc limit 20", [$month.' 00:00:00', $today.' 23:59:59']],
    'admin orders by payment_status' => ["select * from orders where payment_status = 'UNPAID' order by ordered_at desc limit 20", []],
    'customer search LIKE %x% (name/phone/email/code)' => ['select * from customers where is_walk_in = 0 and deleted_at is null and (search_name like ? or phone like ? or email like ? or code like ?) order by id desc limit 20', ['%nguyen%', '%nguyen%', '%nguyen%', '%nguyen%']],
    'customer search incl. address subquery' => ['select * from customers where is_walk_in = 0 and deleted_at is null and (search_name like ? or phone like ? or email like ? or code like ? or id in (select customer_id from customer_addresses where (address_line like ? or ward like ? or district like ? or province like ?))) order by id desc limit 20', ['%le loi%', '%le loi%', '%le loi%', '%le loi%', '%le loi%', '%le loi%', '%le loi%', '%le loi%']],
    'product search search_name LIKE %x%' => ['select * from products where deleted_at is null and (search_name like ? or name like ?) order by id desc', ['%sua%', '%sua%']],
    'product search + sku/barcode EXISTS' => ['select * from products where deleted_at is null and (search_name like ? or name like ? or exists (select * from product_variants where products.id = product_variants.product_id and deleted_at is null and (sku like ? or exists (select * from product_variant_units where product_variants.id = product_variant_units.product_variant_id and exists (select * from product_barcodes where product_variant_units.id = product_barcodes.product_variant_unit_id and barcode like ?))))) order by id desc', ['%sua%', '%sua%', '%sua%', '%sua%']],
    'inventory list stocks (all)' => ['select * from inventory_stocks where warehouse_id = 1 order by product_variant_id, product_variant_unit_id', []],
    'inventory low-stock alerts' => ['select * from inventory_stocks where warehouse_id = 1 and available_quantity <= 10 order by available_quantity', []],
    'inventory batch balances (all)' => ['select * from inventory_batch_balances where warehouse_id = 1 order by on_hand_quantity desc, id', []],
    'inventory expiry alerts' => ['select b.* from inventory_batch_balances b where b.warehouse_id = 1 and b.on_hand_quantity > 0 and exists (select * from inventory_batches ba where b.inventory_batch_id = ba.id and ba.expires_on is not null and ba.expires_on <= ?)', [gmdate('Y-m-d', time() + 30 * 86400)]],
    'inventory transactions latest 100' => ['select * from inventory_transactions where warehouse_id = 1 order by id desc limit 100', []],
    'inventory transactions by unit' => ['select * from inventory_transactions where warehouse_id = 1 and product_variant_unit_id = ? order by id desc limit 100', [4999]],
    'report revenue by day (year)' => ["select o.revenue_date as d, count(*) as orders, sum(o.items_subtotal - o.items_discount_total - o.order_discount_amount - o.returned_amount) as net from orders o where o.revenue_date between ? and ? and o.status <> 'CANCELLED' group by o.revenue_date order by o.revenue_date", [$from, $today]],
    'report revenue by day (month)' => ["select o.revenue_date as d, count(*) as orders, sum(o.items_subtotal - o.items_discount_total - o.order_discount_amount - o.returned_amount) as net from orders o where o.revenue_date between ? and ? and o.status <> 'CANCELLED' group by o.revenue_date order by o.revenue_date", [$month, $today]],
    'report payments by method (year)' => ["select payment_method_code, count(*) c, sum(amount) s from payments where business_date between ? and ? and status = 'SUCCEEDED' and direction = 'IN' group by payment_method_code", [$from, $today]],
    'report debt (accounts with balance)' => ['select a.customer_id, a.balance, c.name from customer_credit_accounts a join customers c on c.id = a.customer_id where a.balance > 0 order by a.balance desc', []],
    'report product sales (year)' => ["select oi.product_variant_unit_id, sum(oi.quantity) q, sum(oi.net_amount) n from order_items oi join orders o on o.id = oi.order_id where o.revenue_date between ? and ? and o.status <> 'CANCELLED' group by oi.product_variant_unit_id order by n desc limit 50", [$from, $today]],
    'report product sales (month)' => ["select oi.product_variant_unit_id, sum(oi.quantity) q, sum(oi.net_amount) n from order_items oi join orders o on o.id = oi.order_id where o.revenue_date between ? and ? and o.status <> 'CANCELLED' group by oi.product_variant_unit_id order by n desc limit 50", [$month, $today]],
    'dashboard open debt total' => ['select coalesce(sum(balance),0) s, count(*) c from customer_credit_accounts where balance > 0', []],
    'dashboard today orders by status' => ['select status, count(*) c from orders where ordered_at >= ? group by status', [$today.' 00:00:00']],
];

echo "| Statement | rows | min / median / max ms | plan (table: type, key, est. rows) |\n|---|---|---|---|\n";
foreach ($q as $label => [$sql, $bindings]) {
    if ($only !== '' && ! str_contains($label, $only)) {
        continue;
    }
    $times = [];
    $rows = 0;
    try {
        DB::select($sql, $bindings); // warm-up
        for ($i = 0; $i < $repeats; $i++) {
            $t = hrtime(true);
            $rows = count(DB::select($sql, $bindings));
            $times[] = (hrtime(true) - $t) / 1e6;
        }
        $plan = [];
        foreach (DB::select('EXPLAIN '.$sql, $bindings) as $row) {
            $r = (array) $row;
            $plan[] = sprintf('%s: %s, %s, %s%s', $r['table'] ?? '-', $r['type'] ?? '-', $r['key'] ?? 'NULL', $r['rows'] ?? '?', isset($r['Extra']) && $r['Extra'] !== '' ? ' ['.$r['Extra'].']' : '');
        }
    } catch (Throwable $e) {
        echo "| {$label} | ERR | - | ".substr(str_replace(['|', "\n"], ' ', $e->getMessage()), 0, 90)." |\n";

        continue;
    }
    sort($times);
    printf("| %s | %d | %.2f / %.2f / %.2f | %s |\n", $label, $rows, $times[0], $times[intdiv(count($times), 2)], $times[count($times) - 1], implode('<br>', $plan));
}
