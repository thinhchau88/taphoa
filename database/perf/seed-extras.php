<?php

/**
 * Second volume seeder (run after seed.php): notification logs, bank transactions, promotions, a cart.
 *   DB_DATABASE=taphoa_perf php database/perf/seed-extras.php
 */

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! str_ends_with((string) DB::connection()->getDatabaseName(), '_perf')) {
    fwrite(STDERR, "Refusing: database name must end in _perf.\n");
    exit(1);
}
if (DB::table('notification_logs')->exists()) {
    fwrite(STDERR, "Extras already seeded.\n");
    exit(1);
}

mt_srand(20261213);
DB::statement('SET foreign_key_checks = 0');
$now = gmdate('Y-m-d H:i:s');
$counts = [];

$rows = [];
$statuses = ['SENT', 'SENT', 'SENT', 'FAILED', 'SKIPPED', 'PENDING'];
for ($i = 1; $i <= 5000; $i++) {
    $at = gmdate('Y-m-d H:i:s', time() - mt_rand(0, 90 * 86400));
    $rows[] = ['type' => 'ORDER_PAID', 'channel' => $i % 3 === 0 ? 'ZALO' : 'EMAIL', 'provider' => $i % 3 === 0 ? 'zalo_zns' : 'mail:log',
        'recipient_type' => 'CUSTOMER', 'recipient' => "khach{$i}@example.test", 'order_id' => mt_rand(1, 50000), 'subject' => 'Đơn hàng đã thanh toán',
        'status' => $statuses[$i % 6], 'retryable' => 0, 'retry_count' => 0, 'dedupe_key' => "perf-seed-{$i}", 'created_at' => $at, 'updated_at' => $at];
}
foreach (array_chunk($rows, 1000) as $c) {
    DB::table('notification_logs')->insert($c);
}
$counts['notification_logs'] = 5000;

$rows = [];
for ($i = 1; $i <= 2000; $i++) {
    $at = gmdate('Y-m-d H:i:s', time() - mt_rand(0, 90 * 86400));
    $rows[] = ['bank_reference' => "PERFREF{$i}", 'direction' => 'IN', 'amount' => mt_rand(5, 500) * 1000, 'transferred_at' => $at, 'content' => 'CK don hang DH'.sprintf('%08d', mt_rand(1, 50000)),
        'sender_name' => 'NGUYEN VAN A', 'source' => 'IMPORT', 'status' => ['UNMATCHED', 'SUGGESTED', 'CONFIRMED', 'REJECTED'][$i % 4], 'created_at' => $at, 'updated_at' => $at];
}
foreach (array_chunk($rows, 1000) as $c) {
    DB::table('bank_transactions')->insert($c);
}
$counts['bank_transactions'] = 2000;

$rows = [];
for ($i = 1; $i <= 50; $i++) {
    $rows[] = ['code' => "PERFKM{$i}", 'name' => "Khuyến mãi {$i}", 'scope' => 'ORDER', 'discount_type' => 'PERCENT', 'discount_value' => 5, 'min_order_amount' => 0,
        'is_active' => 1, 'starts_at' => gmdate('Y-m-d H:i:s', time() - 86400), 'ends_at' => gmdate('Y-m-d H:i:s', time() + 30 * 86400), 'created_at' => $now, 'updated_at' => $now];
}
DB::table('promotions')->insert($rows);
$counts['promotions'] = 50;

$cartId = DB::table('carts')->insertGetId(['customer_id' => 2, 'created_at' => $now, 'updated_at' => $now]);
$units = DB::table('product_variant_units')->where('is_basis', 1)->orderBy('id')->limit(20)->pluck('id');
DB::table('cart_items')->insert($units->map(fn ($u): array => ['cart_id' => $cartId, 'product_variant_unit_id' => $u, 'quantity' => 1, 'created_at' => $now, 'updated_at' => $now])->all());
$counts['cart_items (customer 2)'] = $units->count();

DB::statement('SET foreign_key_checks = 1');
echo json_encode($counts, JSON_PRETTY_PRINT)."\n";
