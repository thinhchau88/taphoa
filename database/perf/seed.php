<?php

/**
 * Volume seeder for performance measurements. NOT part of DatabaseSeeder.
 *
 *   DB_DATABASE=taphoa_perf php artisan migrate --seed --force
 *   DB_DATABASE=taphoa_perf php database/perf/seed.php
 *
 * Refuses to run against any database whose name does not end in `_perf`, and
 * refuses to run twice (it needs an empty catalogue). Deterministic (mt_srand).
 * Explicit primary keys are used so the whole graph can be built with chunked
 * bulk inserts and no read-backs.
 */

declare(strict_types=1);

use App\Shared\Support\TextFolder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = (string) DB::connection()->getDatabaseName();
if (! str_ends_with($database, '_perf')) {
    fwrite(STDERR, "Refusing to seed '{$database}': database name must end in _perf.\n");
    exit(1);
}
if (DB::table('products')->exists()) {
    fwrite(STDERR, "Database '{$database}' already has products; drop and re-migrate first.\n");
    exit(1);
}

mt_srand(20261212);
DB::connection()->disableQueryLog();
// Bulk-load speed: one commit per ~20 chunks instead of one fsync per chunk, and no FK/unique re-checks
// (the generated graph is consistent by construction; a duplicate would still fail on the unique keys at ANALYZE-free reads).
DB::statement('SET foreign_key_checks = 0');
DB::statement('SET unique_checks = 0');
DB::beginTransaction();

const N_CATEGORIES = 20;
const N_PRODUCTS = 5000;
const N_CUSTOMERS = 5000;
const N_ORDERS = 50000;
const N_DEBTS = 2000;
const N_INV_TX = 100000;

$started = microtime(true);
$now = gmdate('Y-m-d H:i:s');
$counts = [];

function bulk(string $table, array &$rows, int $chunk = 1000): void
{
    global $counts;
    static $chunks = 0;
    foreach (array_chunk($rows, $chunk) as $part) {
        DB::table($table)->insert($part);
        if (++$chunks % 20 === 0) {
            DB::commit();
            DB::beginTransaction();
        }
    }
    $counts[$table] = ($counts[$table] ?? 0) + count($rows);
    $rows = [];
}

function pick(array $a): mixed
{
    return $a[mt_rand(0, count($a) - 1)];
}

$nouns = ['Sữa', 'Mì', 'Gạo', 'Dầu ăn', 'Nước mắm', 'Đường', 'Muối', 'Bánh quy', 'Kẹo', 'Trà', 'Cà phê', 'Nước ngọt', 'Bia', 'Xà phòng', 'Bột giặt', 'Giấy vệ sinh', 'Hạt nêm', 'Tương ớt', 'Xúc xích', 'Trứng'];
$brands = ['Ông Thọ', 'Hảo Hảo', 'Vinamilk', 'Neptune', 'Chinsu', 'Biên Hòa', 'Kinh Đô', 'Lipton', 'Trung Nguyên', 'Coca', 'Sài Gòn', 'Lifebuoy', 'Omo', 'Vissan', 'Cholimex'];
$sizes = ['500g', '1kg', '250ml', '1 lít', '330ml', 'gói lớn', 'hộp nhỏ'];
$lastNames = ['Nguyễn', 'Trần', 'Lê', 'Phạm', 'Hoàng', 'Huỳnh', 'Phan', 'Vũ', 'Võ', 'Đặng', 'Bùi', 'Đỗ'];
$middle = ['Văn', 'Thị', 'Hữu', 'Minh', 'Ngọc', 'Quốc', 'Thanh', 'Đức'];
$firstNames = ['An', 'Bình', 'Cường', 'Dũng', 'Hà', 'Hạnh', 'Khoa', 'Lan', 'Long', 'Mai', 'Nam', 'Phúc', 'Quân', 'Sơn', 'Thảo', 'Trang', 'Tuấn', 'Yến'];

// --- categories -------------------------------------------------------------
$rows = [];
for ($c = 1; $c <= N_CATEGORIES; $c++) {
    $rows[] = [
        'id' => $c, 'parent_id' => null, 'name' => "Danh mục {$c}", 'slug' => "danh-muc-{$c}",
        'depth' => 0, 'path' => "/{$c}/", 'sort_order' => $c, 'is_active' => 1,
        'is_featured' => $c <= 6 ? 1 : 0, 'featured_sort_order' => $c,
        'created_at' => $now, 'updated_at' => $now,
    ];
}
bulk('categories', $rows);

// --- products / variants / units / barcodes / prices ------------------------
$piece = 1;   // units.id CAI
$carton = 7;  // units.id THUNG24
$pvu = [];    // product index => [basisPvuId, cartonPvuId]
$basePrice = [];
$rowsP = $rowsV = $rowsU = $rowsB = $rowsPL = [];
for ($p = 1; $p <= N_PRODUCTS; $p++) {
    $name = pick($nouns).' '.pick($brands).' '.pick($sizes)." #{$p}";
    $status = $p % 25 === 0 ? 'DRAFT' : 'ACTIVE';
    $rowsP[] = [
        'id' => $p, 'category_id' => (($p - 1) % N_CATEGORIES) + 1, 'name' => $name, 'slug' => "sp-{$p}",
        'search_name' => TextFolder::fold($name), 'short_description' => 'Mô tả ngắn sản phẩm '.$p,
        'product_type' => 'SIMPLE', 'track_expiry' => 1, 'status' => $status,
        'is_featured' => $p <= 24 ? 1 : 0, 'featured_sort_order' => $p,
        'published_at' => $status === 'ACTIVE' ? gmdate('Y-m-d H:i:s', time() - mt_rand(0, 300) * 86400) : null,
        'created_at' => $now, 'updated_at' => $now,
    ];
    $rowsV[] = [
        'id' => $p, 'product_id' => $p, 'sku' => sprintf('SKU%06d', $p), 'option_signature' => '',
        'is_default' => 1, 'status' => 'ACTIVE', 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now,
    ];
    $b = $p * 2 - 1;
    $c = $p * 2;
    $pvu[$p] = [$b, $c];
    $price = mt_rand(5, 400) * 1000;
    $basePrice[$p] = $price;
    $rowsU[] = ['id' => $b, 'product_variant_id' => $p, 'unit_id' => $piece, 'conversion_factor' => 1, 'is_basis' => 1,
        'sku' => sprintf('SKU%06d-C', $p), 'default_purchase_cost' => $price * 0.7, 'is_active' => 1,
        'created_at' => $now, 'updated_at' => $now];
    $rowsU[] = ['id' => $c, 'product_variant_id' => $p, 'unit_id' => $carton, 'conversion_factor' => 24, 'is_basis' => 0,
        'sku' => sprintf('SKU%06d-T', $p), 'default_purchase_cost' => $price * 0.7 * 24, 'is_active' => 1,
        'created_at' => $now, 'updated_at' => $now];
    $rowsB[] = ['product_variant_unit_id' => $b, 'barcode' => sprintf('893%010d', $b), 'is_primary' => 1, 'created_at' => $now, 'updated_at' => $now];
    $rowsB[] = ['product_variant_unit_id' => $c, 'barcode' => sprintf('893%010d', $c), 'is_primary' => 1, 'created_at' => $now, 'updated_at' => $now];
    $start = '2025-01-01 00:00:00';
    foreach ([[$b, $price, 1], [$c, (int) ($price * 24 * 0.95), 1]] as [$unitId, $unitPrice, $factor]) {
        $rowsPL[] = ['price_list_id' => 1, 'product_variant_unit_id' => $unitId, 'min_quantity' => 1, 'price' => $unitPrice, 'starts_at' => $start, 'created_at' => $now, 'updated_at' => $now];
        $rowsPL[] = ['price_list_id' => 2, 'product_variant_unit_id' => $unitId, 'min_quantity' => 1, 'price' => (int) ($unitPrice * 0.9), 'starts_at' => $start, 'created_at' => $now, 'updated_at' => $now];
    }
    if ($p % 10 === 0) { // quantity tier on the wholesale list
        $rowsPL[] = ['price_list_id' => 2, 'product_variant_unit_id' => $b, 'min_quantity' => 12, 'price' => (int) ($price * 0.85), 'starts_at' => $start, 'created_at' => $now, 'updated_at' => $now];
    }
    if (count($rowsP) >= 1000) {
        bulk('products', $rowsP);
        bulk('product_variants', $rowsV);
        bulk('product_variant_units', $rowsU);
        bulk('product_barcodes', $rowsB);
        bulk('price_list_items', $rowsPL);
    }
}
bulk('products', $rowsP);
bulk('product_variants', $rowsV);
bulk('product_variant_units', $rowsU);
bulk('product_barcodes', $rowsB);
bulk('price_list_items', $rowsPL);

// --- batches, balances, stocks (basis unit only holds stock) ----------------
$rowsBa = $rowsBal = $rowsSt = [];
$balanceId = 0;
$balances = []; // balance id => [variantId, unitId, batchId, cost]
for ($p = 1; $p <= N_PRODUCTS; $p++) {
    $total = 0;
    $cost = $basePrice[$p] * 0.7;
    for ($k = 1; $k <= 2; $k++) {
        $batchId = ($p - 1) * 2 + $k;
        $balanceId++;
        $qty = mt_rand(50, 1500);
        $total += $qty;
        $rowsBa[] = [
            'id' => $batchId, 'warehouse_id' => 1, 'product_variant_id' => $p, 'batch_code' => "LOT{$p}-{$k}",
            'source_type' => 'GOODS_RECEIPT', 'expires_on' => gmdate('Y-m-d', time() + mt_rand(20, 400) * 86400),
            'status' => 'ACTIVE', 'received_at' => gmdate('Y-m-d H:i:s', time() - mt_rand(1, 200) * 86400),
            'created_at' => $now, 'updated_at' => $now,
        ];
        $rowsBal[] = [
            'id' => $balanceId, 'warehouse_id' => 1, 'inventory_batch_id' => $batchId, 'product_variant_id' => $p,
            'product_variant_unit_id' => $pvu[$p][0], 'conversion_factor' => 1, 'on_hand_quantity' => $qty,
            'reserved_quantity' => 0, 'total_cost' => $qty * $cost, 'created_at' => $now, 'updated_at' => $now,
        ];
        $balances[$balanceId] = [$p, $pvu[$p][0], $batchId, $cost, $qty];
    }
    $rowsSt[] = ['warehouse_id' => 1, 'product_variant_id' => $p, 'product_variant_unit_id' => $pvu[$p][0], 'on_hand_quantity' => $total,
        'reserved_quantity' => 0, 'total_cost' => $total * $cost, 'last_unit_cost' => $cost, 'average_unit_cost' => $cost,
        'last_received_at' => $now, 'created_at' => $now, 'updated_at' => $now];
    $rowsSt[] = ['warehouse_id' => 1, 'product_variant_id' => $p, 'product_variant_unit_id' => $pvu[$p][1], 'on_hand_quantity' => 0,
        'reserved_quantity' => 0, 'total_cost' => 0, 'last_unit_cost' => null, 'average_unit_cost' => null,
        'last_received_at' => null, 'created_at' => $now, 'updated_at' => $now];
    if (count($rowsSt) >= 2000) {
        bulk('inventory_batches', $rowsBa);
        bulk('inventory_batch_balances', $rowsBal);
        bulk('inventory_stocks', $rowsSt);
    }
}
bulk('inventory_batches', $rowsBa);
bulk('inventory_batch_balances', $rowsBal);
bulk('inventory_stocks', $rowsSt);

// --- customers (id 1 is the seeded walk-in) ---------------------------------
$hash = Hash::make('Perf@12345');
$rows = $addr = [];
$custIds = [];
for ($i = 1; $i <= N_CUSTOMERS; $i++) {
    $id = $i + 1;
    $custIds[] = $id;
    $name = pick($lastNames).' '.pick($middle).' '.pick($firstNames);
    $phone = sprintf('09%08d', $i * 7 % 100000000 + 1000000);
    $rows[] = [
        'id' => $id, 'code' => sprintf('KH%06d', $id), 'customer_group_id' => $i % 5 === 0 ? 2 : 1,
        'price_list_id' => $i % 5 === 0 ? 2 : null, 'name' => $name, 'search_name' => TextFolder::fold($name),
        'phone' => $phone, 'email' => "khach{$i}@example.test", 'password' => $hash,
        'credit_enabled' => $i <= N_DEBTS ? 1 : 0, 'status' => 'ACTIVE',
        'created_at' => $now, 'updated_at' => $now,
    ];
    $addr[] = ['customer_id' => $id, 'recipient_name' => $name, 'phone' => $phone,
        'address_line' => mt_rand(1, 400).' Đường Lê Lợi', 'ward' => 'Phường '.mt_rand(1, 20), 'district' => 'Quận '.mt_rand(1, 12),
        'province' => 'TP. Hồ Chí Minh', 'is_default' => 1, 'created_at' => $now, 'updated_at' => $now];
    if (count($rows) >= 1000) {
        bulk('customers', $rows);
        bulk('customer_addresses', $addr);
    }
}
bulk('customers', $rows);
bulk('customer_addresses', $addr);

// --- orders, items, allocations, payments, inventory transactions -----------
$methods = ['CASH', 'CASH', 'CASH', 'BANK_TRANSFER', 'COD', 'MOMO', 'ZALOPAY'];
$oRows = $iRows = $aRows = $payRows = $txRows = [];
$itemId = 0;
$allocId = 0;
$txId = 0;
$payId = 0;
$balanceCount = count($balances);
$debtOrders = []; // order id => [customerId, amount, orderedAt]

// One RECEIPT per balance first.
foreach ($balances as $bid => [$v, $u, $batch, $cost, $qty]) {
    $txId++;
    $txRows[] = [
        'id' => $txId, 'warehouse_id' => 1, 'product_variant_id' => $v, 'inventory_batch_id' => $batch,
        'inventory_batch_balance_id' => $bid, 'product_variant_unit_id' => $u, 'conversion_factor' => 1,
        'type' => 'RECEIPT', 'on_hand_change' => $qty, 'basis_quantity_change' => $qty, 'cost_change' => $qty * $cost,
        'on_hand_after' => $qty, 'reserved_after' => 0, 'total_cost_after' => $qty * $cost,
        'source_type' => 'GOODS_RECEIPT', 'source_id' => $batch, 'actor_type' => 'ADMIN', 'actor_id' => 1,
        'occurred_at' => $now, 'created_at' => $now,
    ];
}
bulk('inventory_transactions', $txRows);

$todayTs = time();
for ($o = 1; $o <= N_ORDERS; $o++) {
    $customerId = $o % 4 === 0 ? 1 : pick($custIds); // 25% walk-in
    $orderedTs = $todayTs - mt_rand(0, 365 * 86400);
    $orderedAt = gmdate('Y-m-d H:i:s', $orderedTs);
    $revenueDate = gmdate('Y-m-d', $orderedTs + 7 * 3600);
    $channel = $customerId === 1 ? 'POS' : (mt_rand(0, 2) === 0 ? 'POS' : 'ONLINE');
    $r = mt_rand(1, 100);
    $status = $r <= 90 ? 'COMPLETED' : ($r <= 95 ? 'CANCELLED' : 'PENDING');
    $nItems = mt_rand(1, 3);
    $subtotal = 0;
    $costTotal = 0;
    $chosen = [];
    for ($k = 0; $k < $nItems; $k++) {
        $p = mt_rand(1, N_PRODUCTS);
        if (isset($chosen[$p])) {
            continue;
        }
        $chosen[$p] = true;
        $itemId++;
        $qty = mt_rand(1, 6);
        $price = $basePrice[$p];
        $line = $qty * $price;
        $unitCost = $price * 0.7;
        $subtotal += $line;
        $costTotal += $qty * $unitCost;
        $iRows[] = [
            'id' => $itemId, 'order_id' => $o, 'product_id' => $p, 'product_variant_id' => $p, 'product_variant_unit_id' => $pvu[$p][0],
            'sku' => sprintf('SKU%06d', $p), 'product_name' => "Sản phẩm {$p}", 'variant_name' => '', 'unit_name' => 'Cái',
            'conversion_factor' => 1, 'price_list_id' => 1, 'quantity' => $qty, 'unit_price' => $price, 'line_total' => $line,
            'net_amount' => $line, 'unit_cost' => $unitCost, 'cost_total' => $qty * $unitCost, 'created_at' => $orderedAt, 'updated_at' => $orderedAt,
        ];
        $balId = ($p - 1) * 2 + 1;
        $allocId++;
        $aRows[] = ['order_item_id' => $itemId, 'inventory_batch_id' => $balances[$balId][2], 'inventory_batch_balance_id' => $balId,
            'quantity' => $qty, 'unit_cost' => $unitCost, 'total_cost' => $qty * $unitCost, 'created_at' => $orderedAt];
        if ($txId < N_INV_TX && $status !== 'CANCELLED') {
            $txId++;
            $txRows[] = [
                'id' => $txId, 'warehouse_id' => 1, 'product_variant_id' => $p, 'inventory_batch_id' => $balances[$balId][2],
                'inventory_batch_balance_id' => $balId, 'product_variant_unit_id' => $pvu[$p][0], 'conversion_factor' => 1,
                'type' => 'SALE_ISSUE', 'on_hand_change' => -$qty, 'basis_quantity_change' => -$qty, 'cost_change' => -$qty * $unitCost,
                'on_hand_after' => 1000, 'reserved_after' => 0, 'total_cost_after' => 1000 * $unitCost,
                'source_type' => 'ORDER', 'source_id' => $o, 'source_line_id' => $itemId, 'actor_type' => 'ADMIN', 'actor_id' => 1,
                'occurred_at' => $orderedAt, 'created_at' => $orderedAt,
            ];
        }
    }
    $method = $channel === 'ONLINE' ? pick(['COD', 'BANK_TRANSFER', 'MOMO', 'ZALOPAY']) : pick(['CASH', 'CASH', 'CASH', 'BANK_TRANSFER']);
    $onCredit = $status === 'COMPLETED' && $customerId > 1 && $customerId <= N_DEBTS + 1 && count($debtOrders) < N_DEBTS && $o % 20 === 0;
    if ($onCredit) {
        $method = 'CREDIT';
        $debtOrders[$o] = [$customerId, $subtotal, $orderedAt];
    }
    $paid = $status === 'COMPLETED' && ! $onCredit;
    $cust = $customerId === 1 ? ['Khách lẻ', null, null] : ['Khách '.$customerId, sprintf('09%08d', ($customerId - 1) * 7 % 100000000 + 1000000), 'khach'.($customerId - 1).'@example.test'];
    $oRows[] = [
        'id' => $o, 'code' => sprintf('DH%08d', $o), 'channel' => $channel, 'fulfilment_type' => $channel === 'POS' ? 'COUNTER' : 'DELIVERY',
        'customer_id' => $customerId, 'is_walk_in' => $customerId === 1 ? 1 : 0, 'customer_name' => $cust[0], 'customer_phone' => $cust[1], 'customer_email' => $cust[2],
        'customer_group_code' => 'RETAIL', 'customer_group_name' => 'Khách lẻ', 'price_list_id' => 1, 'price_list_code' => 'RETAIL', 'price_list_name' => 'Giá lẻ',
        'status' => $status, 'payment_status' => $paid ? 'PAID' : 'UNPAID', 'inventory_status' => $status === 'CANCELLED' ? 'RELEASED' : ($status === 'COMPLETED' ? 'ISSUED' : 'RESERVED'),
        'debt_status' => $onCredit ? 'OUTSTANDING' : 'NONE', 'payment_method_code' => $method,
        'items_subtotal' => $subtotal, 'grand_total' => $subtotal, 'paid_amount' => $paid ? $subtotal : 0, 'credit_amount' => $onCredit ? $subtotal : 0,
        'cost_total' => $costTotal, 'ordered_at' => $orderedAt, 'completed_at' => $status === 'COMPLETED' ? $orderedAt : null,
        'revenue_date' => $status === 'CANCELLED' ? null : $revenueDate, 'created_at' => $orderedAt, 'updated_at' => $orderedAt,
    ];
    if ($paid) {
        $payId++;
        $payRows[] = [
            'id' => $payId, 'code' => sprintf('TT%08d', $payId), 'order_id' => $o, 'customer_id' => $customerId, 'direction' => 'IN',
            'purpose' => 'ORDER_PAYMENT', 'payment_method_code' => $method, 'status' => 'SUCCEEDED', 'amount' => $subtotal,
            'paid_at' => $orderedAt, 'business_date' => $revenueDate, 'created_at' => $orderedAt, 'updated_at' => $orderedAt,
        ];
    }
    if (count($oRows) >= 1000) {
        bulk('orders', $oRows);
        bulk('order_items', $iRows);
        bulk('order_item_allocations', $aRows);
        bulk('payments', $payRows);
        bulk('inventory_transactions', $txRows);
    }
}
bulk('orders', $oRows);
bulk('order_items', $iRows);
bulk('order_item_allocations', $aRows);
bulk('payments', $payRows);
bulk('inventory_transactions', $txRows);

// --- credit accounts and debts ----------------------------------------------
$acc = $debt = $ctx = [];
$accountOf = [];
foreach (array_slice($custIds, 0, N_DEBTS) as $idx => $cid) {
    $accountOf[$cid] = $idx + 1;
}
$balance = [];
$debtId = 0;
foreach ($debtOrders as $oid => [$cid, $amount, $at]) {
    $debtId++;
    $aid = $accountOf[$cid];
    $balance[$aid] = ($balance[$aid] ?? 0) + $amount;
    $debt[] = ['id' => $debtId, 'credit_account_id' => $aid, 'customer_id' => $cid, 'order_id' => $oid, 'source_type' => 'ORDER',
        'original_amount' => $amount, 'settled_amount' => 0, 'status' => 'OPEN', 'opened_at' => $at, 'created_at' => $at, 'updated_at' => $at];
    $ctx[] = ['credit_account_id' => $aid, 'customer_id' => $cid, 'sequence_no' => 1 + (int) floor($debtId / max(1, N_DEBTS)), 'type' => 'DEBIT', 'amount' => $amount,
        'balance_after' => $balance[$aid], 'order_id' => $oid, 'actor_type' => 'ADMIN', 'actor_id' => 1, 'occurred_at' => $at, 'created_at' => $at];
}
// Top up so there are exactly N_DEBTS open debts: opening balances for customers not covered above.
$cid = null;
foreach ($accountOf as $cid => $aid) {
    if ($debtId >= N_DEBTS) {
        break;
    }
    if (isset($balance[$aid])) {
        continue;
    }
    $debtId++;
    $amount = mt_rand(1, 50) * 10000;
    $balance[$aid] = $amount;
    $debt[] = ['id' => $debtId, 'credit_account_id' => $aid, 'customer_id' => $cid, 'source_type' => 'OPENING_BALANCE',
        'original_amount' => $amount, 'settled_amount' => 0, 'status' => 'OPEN', 'opened_at' => $now, 'created_at' => $now, 'updated_at' => $now];
    $ctx[] = ['credit_account_id' => $aid, 'customer_id' => $cid, 'sequence_no' => 1, 'type' => 'DEBIT', 'amount' => $amount,
        'balance_after' => $amount, 'actor_type' => 'ADMIN', 'actor_id' => 1, 'occurred_at' => $now, 'created_at' => $now];
}
// Fix sequence numbers so (account, sequence_no) is unique.
$seq = [];
foreach ($ctx as $i => $row) {
    $seq[$row['credit_account_id']] = ($seq[$row['credit_account_id']] ?? 0) + 1;
    $ctx[$i]['sequence_no'] = $seq[$row['credit_account_id']];
}
foreach ($accountOf as $cid => $aid) {
    $acc[] = ['id' => $aid, 'customer_id' => $cid, 'balance' => $balance[$aid] ?? 0, 'total_charged' => $balance[$aid] ?? 0,
        'total_paid' => 0, 'last_sequence_no' => $seq[$aid] ?? 0, 'created_at' => $now, 'updated_at' => $now];
}
bulk('customer_credit_accounts', $acc);
bulk('customer_debts', $debt);
bulk('credit_transactions', $ctx);

DB::commit();
DB::statement('SET foreign_key_checks = 1');
DB::statement('SET unique_checks = 1');
$counts['_elapsed_seconds'] = round(microtime(true) - $started, 1);
DB::statement('ANALYZE TABLE products, product_variants, product_variant_units, product_barcodes, price_list_items, inventory_batches, inventory_batch_balances, inventory_stocks, inventory_transactions, customers, orders, order_items, order_item_allocations, payments, customer_debts, credit_transactions');
echo json_encode($counts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n";
