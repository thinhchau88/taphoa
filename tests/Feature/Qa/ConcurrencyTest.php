<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Modules\Admin\Models\Admin;
use App\Modules\Credit\Contracts\CreditLedger;
use App\Modules\Inventory\Models\InventoryBatchBalance;
use App\Modules\Inventory\Models\InventoryStock;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Order\Models\Order;
use App\Modules\Sales\DTOs\SaleLineInput;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Qa\Support\Reconciler;
use Tests\TestCase;
use Throwable;

/**
 * Phase 12 §3 — REAL concurrency: several PHP processes hit the same database at the same
 * instant (barrier timestamp), exactly like parallel web requests would.
 *
 * Why a separate database and no RefreshDatabase: the workers are separate OS processes, so the
 * data they race over must be committed, which the transaction-wrapped feature tests cannot do.
 * This class therefore migrates and seeds its own database `<DB_DATABASE>_conc` once per run and
 * never touches the normal test database. Set QA_SKIP_CONCURRENCY=1 to skip it (it adds the
 * cost of one extra migrate:fresh to the suite).
 *
 * Limitations (see docs/qa-financial-inventory.md): the development database is MariaDB 10.4,
 * not MySQL 8; InnoDB row-lock semantics are the same for the statements used here, but the
 * result must be re-run on MySQL 8 before it is quoted as a MySQL 8 result.
 */
class ConcurrencyTest extends TestCase
{
    use QaFixtures;

    private static bool $prepared = false;

    private string $concDatabase = '';

    protected function setUp(): void
    {
        parent::setUp();

        if (! function_exists('proc_open')) {
            $this->markTestSkipped('proc_open is disabled: real multi-process concurrency cannot run here.');
        }
        if (getenv('QA_SKIP_CONCURRENCY') === '1') {
            $this->markTestSkipped('QA_SKIP_CONCURRENCY=1');
        }
        if (! in_array(config('database.connections.'.config('database.default').'.driver'), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Concurrency test needs a MySQL-family server (row locks); SQLite cannot be raced.');
        }

        $connection = (string) config('database.default');
        $base = (string) config("database.connections.{$connection}.database");
        $this->concDatabase = str_ends_with($base, '_conc') ? $base : $base.'_conc';

        try {
            DB::connection($connection)->getPdo()->exec("CREATE DATABASE IF NOT EXISTS `{$this->concDatabase}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        } catch (Throwable $e) {
            $this->markTestSkipped('Cannot create the private concurrency database: '.$e->getMessage());
        }

        config(["database.connections.{$connection}.database" => $this->concDatabase]);
        DB::purge($connection);

        if (! self::$prepared) {
            Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);
            self::$prepared = true;
        }

        $this->admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
    }

    protected function tearDown(): void
    {
        DB::purge((string) config('database.default'));
        parent::tearDown();
    }

    // ------------------------------------------------------------------------------------------------

    /**
     * @param  list<array<string, mixed>>  $jobs
     * @return list<array<string, mixed>> one decoded outcome per job, in job order
     */
    private function race(array $jobs): array
    {
        $script = __DIR__.'/Support/concurrency_worker.php';
        $start = microtime(true) + 12.0; // workers need a few seconds to boot; they all wait for this instant
        $env = array_merge(getenv() ?: [], [
            'DB_DATABASE' => $this->concDatabase,
            'APP_ENV' => 'testing',
            'QUEUE_CONNECTION' => 'sync',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'MAIL_MAILER' => 'array',
        ]);

        $procs = [];
        foreach ($jobs as $i => $job) {
            $job['start'] = $start;
            $job['admin_id'] = $this->admin->id;
            $process = proc_open(
                [PHP_BINARY, $script, json_encode($job, JSON_THROW_ON_ERROR)],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                dirname(__DIR__, 3),
                $env,
            );
            $this->assertIsResource($process, 'could not start worker '.$i);
            $procs[$i] = [$process, $pipes];
        }

        $results = [];
        foreach ($procs as $i => [$process, $pipes]) {
            $stdout = (string) stream_get_contents($pipes[1]);
            $stderr = (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);

            $lines = array_values(array_filter(array_map('trim', explode("\n", $stdout)), fn (string $l): bool => str_starts_with($l, '{')));
            $decoded = $lines === [] ? null : json_decode((string) end($lines), true);
            if (! is_array($decoded)) {
                $this->fail("worker {$i} produced no result.\nstdout: {$stdout}\nstderr: ".mb_substr($stderr, 0, 800));
            }
            $results[$i] = $decoded;
        }

        // prove the requests really overlapped: every worker fired within a small window
        $fired = array_map(fn (array $r): float => (float) ($r['fired'] ?? 0), $results);
        $spread = max($fired) - min($fired);
        $this->assertLessThan(1.5, $spread, 'workers did not fire together (spread '.round($spread, 3).'s)');
        foreach ($results as $r) {
            $this->assertNotSame('boot', $r['kind'] ?? null, 'worker failed to boot: '.json_encode($r));
        }

        return $results;
    }

    /**
     * @param  list<array<string, mixed>>  $results
     * @return array{ok: int, business: array<string, int>, errors: array<string, int>, deadlocks: int}
     */
    private function summarise(array $results): array
    {
        $summary = ['ok' => 0, 'business' => [], 'errors' => [], 'deadlocks' => 0];
        foreach ($results as $r) {
            if ($r['ok'] === true) {
                $summary['ok']++;

                continue;
            }
            if (($r['kind'] ?? '') === 'business') {
                $summary['business'][$r['code']] = ($summary['business'][$r['code']] ?? 0) + 1;
            } else {
                $key = ($r['class'] ?? 'error').': '.mb_substr((string) ($r['message'] ?? ''), 0, 90);
                $summary['errors'][$key] = ($summary['errors'][$key] ?? 0) + 1;
            }
            if (preg_match('/deadlock|1213|40001|lock wait timeout/i', (string) ($r['message'] ?? '')) === 1) {
                $summary['deadlocks']++;
            }
        }

        return $summary;
    }

    private function assertReconciles(): void
    {
        $violations = Reconciler::violations();
        $this->assertSame([], $violations, "Reconciliation violations after the race:\n".implode("\n", $violations));
    }

    private function unitStock(int $unitId): InventoryStock
    {
        return InventoryStock::query()->where('product_variant_unit_id', $unitId)->sole();
    }

    // ------------------------------------------------------------------------------------------------

    public function test_eight_registers_race_for_the_last_five_units_across_two_batches(): void
    {
        $unit = $this->simpleProduct('CC-LAST', 10000);
        $this->receive([
            ['variant_unit_id' => $unit, 'quantity' => 3, 'unit_cost' => 7001, 'batch_code' => 'L1', 'expires_on' => $this->day(10)],
            ['variant_unit_id' => $unit, 'quantity' => 2, 'unit_cost' => 7003, 'batch_code' => 'L2', 'expires_on' => $this->day(40)],
        ]);
        $walkIn = $this->walkIn();

        $jobs = [];
        for ($i = 0; $i < 8; $i++) {
            $jobs[] = ['action' => 'pos_sale', 'customer_id' => $walkIn, 'unit_id' => $unit, 'quantity' => 1, 'pay' => '10000', 'key' => "cc-last-{$i}"];
        }
        $summary = $this->summarise($this->race($jobs));

        $this->assertSame(0, $summary['deadlocks'], 'deadlock: '.json_encode($summary));
        $this->assertSame([], $summary['errors'], json_encode($summary));
        $this->assertSame(5, $summary['ok'], 'exactly the 5 units that exist can be sold: '.json_encode($summary));
        $this->assertSame(3, array_sum($summary['business']), 'losers must be told there is no stock: '.json_encode($summary));
        $this->assertSame([], array_diff(array_keys($summary['business']), ['sales.insufficient_stock', 'inventory.insufficient_stock']));
        $this->assertSame(0, $this->unitStock($unit)->on_hand_quantity);
        $this->assertSame(5, Order::query()->where('idempotency_key', 'like', 'cc-last-%')->count());
        // cost is consumed exactly: 3 x 7,001 + 2 x 7,003 = 35,009
        $this->assertEquals(35009, Order::query()->where('idempotency_key', 'like', 'cc-last-%')->sum('cost_total'));
        $this->assertSame(0, InventoryBatchBalance::query()->where('product_variant_unit_id', $unit)->where('on_hand_quantity', '>', 0)->count());
        $this->assertReconciles();
    }

    public function test_six_online_checkouts_race_for_three_units_and_reservations_never_oversell(): void
    {
        $unit = $this->simpleProduct('CC-RES', 10000);
        $this->receive([['variant_unit_id' => $unit, 'quantity' => 3, 'unit_cost' => 6000, 'batch_code' => 'RS', 'expires_on' => $this->day(30)]]);

        $jobs = [];
        for ($i = 0; $i < 6; $i++) {
            $jobs[] = ['action' => 'online_order', 'customer_id' => $this->customer('Khách đua '.$i), 'unit_id' => $unit, 'quantity' => 1, 'key' => "cc-res-{$i}"];
        }
        $summary = $this->summarise($this->race($jobs));

        $this->assertSame(0, $summary['deadlocks'], 'deadlock: '.json_encode($summary));
        $this->assertSame([], $summary['errors'], json_encode($summary));
        $this->assertSame(3, $summary['ok'], json_encode($summary));
        $this->assertSame(3, array_sum($summary['business']));
        $this->assertSame([], array_diff(array_keys($summary['business']), ['sales.insufficient_stock', 'inventory.insufficient_stock']));
        $stock = $this->unitStock($unit);
        $this->assertSame([3, 3, 0], [$stock->on_hand_quantity, $stock->reserved_quantity, $stock->available_quantity]);
        $this->assertReconciles();
    }

    public function test_one_checkout_submitted_by_six_clients_at_once_creates_one_order(): void
    {
        $unit = $this->simpleProduct('CC-DUP', 10000);
        $this->receive([['variant_unit_id' => $unit, 'quantity' => 10, 'unit_cost' => 6000, 'batch_code' => 'DP', 'expires_on' => $this->day(30)]]);
        $customer = $this->customer('Khách bấm đúp');
        $walkIn = $this->walkIn();

        $online = [];
        $pos = [];
        for ($i = 0; $i < 6; $i++) {
            $online[] = ['action' => 'online_order', 'customer_id' => $customer, 'unit_id' => $unit, 'quantity' => 2, 'key' => 'cc-dup-online'];
            $pos[] = ['action' => 'pos_sale', 'customer_id' => $walkIn, 'unit_id' => $unit, 'quantity' => 1, 'pay' => '10000', 'key' => 'cc-dup-pos'];
        }
        $summary = $this->summarise($this->race([...$online, ...$pos]));

        $this->assertSame(0, $summary['deadlocks'], 'deadlock: '.json_encode($summary));
        // whatever the losers return (the same order, or a clean error), nothing may be created twice
        $this->assertSame(1, Order::query()->where('idempotency_key', 'cc-dup-online')->count(), json_encode($summary));
        $this->assertSame(1, Order::query()->where('idempotency_key', 'cc-dup-pos')->count(), json_encode($summary));
        $stock = $this->unitStock($unit);
        $this->assertSame([9, 2], [$stock->on_hand_quantity, $stock->reserved_quantity]); // 10 - 1 sold (POS) = 9 on hand, 2 of them reserved (online)
        $posOrder = Order::query()->where('idempotency_key', 'cc-dup-pos')->sole();
        $this->assertSame(1, DB::table('payments')->where('order_id', $posOrder->id)->count());
        $this->assertSame('10000.00', $posOrder->paid_amount);
        // the clients that did not win must have been told the truth: same order, or a clean "already exists" style error
        $this->assertSame([], $summary['errors'], 'duplicate submissions surfaced raw errors: '.json_encode($summary));
        $this->assertReconciles();
    }

    public function test_parallel_payments_never_overpay_an_order(): void
    {
        $unit = $this->simpleProduct('CC-PAY', 50000);
        $this->receive([['variant_unit_id' => $unit, 'quantity' => 10, 'unit_cost' => 30000, 'batch_code' => 'PY', 'expires_on' => $this->day(30)]]);
        $customer = $this->customer('Khách trả tiền');
        $order = $this->sales()->placeOnlineOrder($this->onlineRequest($customer, [new SaleLineInput($unit, 2)], key: 'cc-pay-order')); // 100,000

        // six clients each try to pay 30,000: only three fit
        $jobs = [];
        for ($i = 0; $i < 6; $i++) {
            $jobs[] = ['action' => 'pay', 'order_id' => $order->id, 'amount' => '30000', 'key' => "cc-pay-{$i}"];
        }
        $summary = $this->summarise($this->race($jobs));

        $this->assertSame(0, $summary['deadlocks'], 'deadlock: '.json_encode($summary));
        $this->assertSame([], $summary['errors'], json_encode($summary));
        $this->assertSame(3, $summary['ok'], json_encode($summary));
        $this->assertSame(['order.payment_exceeds_outstanding' => 3], $summary['business']);
        $this->assertSame('90000.00', Order::query()->findOrFail($order->id)->paid_amount);
        $this->assertEquals(90000, DB::table('payments')->where('order_id', $order->id)->where('status', 'SUCCEEDED')->sum('amount'));

        // the same payment submitted by four clients at once records one payment
        $second = $this->sales()->placeOnlineOrder($this->onlineRequest($customer, [new SaleLineInput($unit, 1)], key: 'cc-pay-order-2')); // 50,000
        $jobs = [];
        for ($i = 0; $i < 4; $i++) {
            $jobs[] = ['action' => 'pay', 'order_id' => $second->id, 'amount' => '50000', 'key' => 'cc-pay-same'];
        }
        $same = $this->summarise($this->race($jobs));
        $this->assertSame(0, $same['deadlocks'], json_encode($same));
        $this->assertSame([], $same['errors'], 'duplicate payment submissions surfaced raw errors: '.json_encode($same));
        $this->assertSame(1, DB::table('payments')->where('idempotency_key', 'cc-pay-same')->count());
        $this->assertSame('50000.00', Order::query()->findOrFail($second->id)->paid_amount);
        $this->assertReconciles();
    }

    public function test_parallel_repayments_reduce_the_debt_exactly_once_each(): void
    {
        $unit = $this->simpleProduct('CC-DEBT', 100000);
        $this->receive([['variant_unit_id' => $unit, 'quantity' => 20, 'unit_cost' => 60000, 'batch_code' => 'DB', 'expires_on' => $this->day(30)]]);
        $customer = $this->customer('Khách nợ đua', credit: true);
        for ($i = 1; $i <= 3; $i++) { // three debts of 100,000 each
            $this->sales()->placePosOrder($this->posRequest($customer, [new SaleLineInput($unit, 1)], [], key: "cc-debt-{$i}", method: 'CREDIT'));
        }
        $credit = app(CreditLedger::class);
        $this->assertSame('300000.00', $credit->findAccountByCustomer($customer)?->balance);

        // six clients each repay 100,000: exactly three fit
        $jobs = [];
        for ($i = 0; $i < 6; $i++) {
            $jobs[] = ['action' => 'repay', 'customer_id' => $customer, 'amount' => '100000', 'key' => "cc-repay-{$i}"];
        }
        $summary = $this->summarise($this->race($jobs));

        $this->assertSame(0, $summary['deadlocks'], 'deadlock: '.json_encode($summary));
        $this->assertSame([], $summary['errors'], json_encode($summary));
        $this->assertSame(3, $summary['ok'], json_encode($summary));
        $this->assertSame(['credit.repayment_exceeds_balance' => 3], $summary['business']);
        $this->assertSame('0.00', $credit->findAccountByCustomer($customer)?->balance);
        $this->assertSame(0, DB::table('customer_debts')->where('customer_id', $customer)->where('status', 'OPEN')->count());
        $this->assertSame(3, DB::table('payments')->where('customer_id', $customer)->where('purpose', 'DEBT_REPAYMENT')->count());

        // the same repayment submitted by four clients at once (replay key) is applied once
        $other = $this->customer('Khách nợ bấm đúp', credit: true);
        $this->sales()->placePosOrder($this->posRequest($other, [new SaleLineInput($unit, 2)], [], key: 'cc-debt-other', method: 'CREDIT')); // 200,000
        $jobs = [];
        for ($i = 0; $i < 4; $i++) {
            $jobs[] = ['action' => 'repay', 'customer_id' => $other, 'amount' => '50000', 'key' => 'cc-repay-same'];
        }
        $same = $this->summarise($this->race($jobs));
        $this->assertSame(0, $same['deadlocks'], json_encode($same));
        $this->assertSame([], $same['errors'], json_encode($same));
        $this->assertSame('150000.00', $credit->findAccountByCustomer($other)?->balance);
        $this->assertSame(1, DB::table('payments')->where('customer_id', $other)->where('purpose', 'DEBT_REPAYMENT')->count());
        $this->assertReconciles();
    }

    public function test_cancel_racing_with_shipping_leaves_a_consistent_order_and_stock(): void
    {
        $unit = $this->simpleProduct('CC-SHIP', 100000);
        $this->receive([['variant_unit_id' => $unit, 'quantity' => 10, 'unit_cost' => 55555, 'batch_code' => 'SH', 'expires_on' => $this->day(30)]]);
        $customer = $this->customer('Khách đơn đua');

        $orderIds = [];
        for ($i = 0; $i < 4; $i++) {
            $order = $this->sales()->placeOnlineOrder($this->onlineRequest($customer, [new SaleLineInput($unit, 2)], key: "cc-ship-{$i}"));
            $this->sales()->transitionOrder($order->id, OrderStatus::CONFIRMED, $this->admin->id, $this->admin->name);
            $orderIds[] = $order->id;
        }
        $jobs = [];
        foreach ($orderIds as $id) {
            $jobs[] = ['action' => 'cancel', 'order_id' => $id];
            $jobs[] = ['action' => 'ship', 'order_id' => $id];
        }
        $summary = $this->summarise($this->race($jobs));

        $this->assertSame(0, $summary['deadlocks'], 'deadlock: '.json_encode($summary));
        // every order ends either CANCELLED (stock free again) or SHIPPING (stock issued); never both, never half
        $onHand = 10;
        foreach ($orderIds as $id) {
            $order = Order::query()->findOrFail($id);
            $this->assertContains($order->status, [OrderStatus::CANCELLED, OrderStatus::SHIPPING]);
            if ($order->status === OrderStatus::SHIPPING) {
                $onHand -= 2;
            }
        }
        $stock = $this->unitStock($unit);
        $this->assertSame([$onHand, 0], [$stock->on_hand_quantity, $stock->reserved_quantity], json_encode($summary));
        $this->assertReconciles();
    }

    public function test_repayment_racing_with_cancelling_the_credit_order_does_not_deadlock_or_double_count(): void
    {
        $unit = $this->simpleProduct('CC-RPCX', 100000);
        $this->receive([['variant_unit_id' => $unit, 'quantity' => 20, 'unit_cost' => 60000, 'batch_code' => 'RX', 'expires_on' => $this->day(30)]]);
        $credit = app(CreditLedger::class);

        $orderIds = [];
        $customers = [];
        for ($i = 0; $i < 4; $i++) { // four customers, each owing 200,000 for one order
            $customers[$i] = $this->customer('Khách đua hủy '.$i, credit: true);
            $orderIds[$i] = $this->sales()->placePosOrder($this->posRequest($customers[$i], [new SaleLineInput($unit, 2)], [], key: "cc-rpcx-{$i}", method: 'CREDIT'))->id;
        }
        $jobs = [];
        foreach ($orderIds as $i => $orderId) {
            $jobs[] = ['action' => 'cancel', 'order_id' => $orderId];
            $jobs[] = ['action' => 'repay', 'customer_id' => $customers[$i], 'amount' => '120000', 'key' => "cc-rpcx-pay-{$i}"];
        }
        $summary = $this->summarise($this->race($jobs));

        $this->assertSame(0, $summary['deadlocks'], 'deadlock: '.json_encode($summary));
        foreach ($customers as $i => $customerId) {
            // however the race ended, the customer owes nothing for the cancelled order,
            // and any money that was repaid is a refund obligation of exactly that amount
            $this->assertSame('0.00', $credit->findAccountByCustomer($customerId)?->balance, json_encode($summary));
            $order = Order::query()->findOrFail($orderIds[$i]);
            $this->assertSame(OrderStatus::CANCELLED, $order->status);
            $refund = (float) DB::table('refunds')->where('order_id', $order->id)->sum('amount');
            $this->assertEquals((float) $order->paid_amount - (float) $order->refunded_amount, $refund);
        }
        $this->assertReconciles();
    }

    public function test_stock_conversion_racing_with_pos_sales_never_oversells_or_deadlocks(): void
    {
        $beer = $this->beerProduct('CC-CONV', canPrice: 25000, cartonPrice: 560000);
        $this->receive([[
            'variant_unit_id' => $beer['carton'],
            'quantity' => 4,
            'unit_cost' => 480000,
            'batch_code' => 'CV-RACE',
            'expires_on' => $this->day(90),
        ]]);
        $batchId = (int) DB::table('inventory_batches')->where('batch_code', 'CV-RACE')->value('id');
        $customer = $this->customer('Khách mua thùng đua');

        // 4 cartons in stock: 4 workers try to convert 1 carton -> 24 cans AND 4 workers try to sell 1 carton at once
        $jobs = [];
        for ($i = 0; $i < 4; $i++) {
            $jobs[] = [
                'action' => 'convert',
                'batch_id' => $batchId,
                'source_unit_id' => $beer['carton'],
                'target_unit_id' => $beer['can'],
                'quantity' => 1,
                'key' => "cc-conv-{$i}",
            ];
            $jobs[] = [
                'action' => 'pos_sale',
                'customer_id' => $customer,
                'unit_id' => $beer['carton'],
                'quantity' => 1,
                'pay' => '560000',
                'key' => "cc-conv-sale-{$i}",
            ];
        }

        $results = $this->race($jobs);
        $summary = $this->summarise($results);

        $this->assertSame(0, $summary['deadlocks'], 'deadlock: '.json_encode($summary));
        $this->assertSame([], $summary['errors'], 'unexpected error: '.json_encode($summary));
        $this->assertSame(4, $summary['ok'], 'exactly 4 cartons total may succeed (convert + sell): '.json_encode($summary));

        $convertedCount = 0;
        $soldCount = 0;
        foreach ($results as $r) {
            if ($r['ok'] !== true) {
                continue;
            }
            if (isset($r['result']['conversion_id'])) {
                $convertedCount++;
            } elseif (isset($r['result']['order_id'])) {
                $soldCount++;
            }
        }

        $this->assertSame(4, $convertedCount + $soldCount);

        $cartonStock = $this->unitStock($beer['carton']);
        $canStock = $this->unitStock($beer['can']);
        $this->assertSame(0, $cartonStock->on_hand_quantity);
        $this->assertSame('0.00', $cartonStock->total_cost);
        $this->assertSame($convertedCount * 24, $canStock->on_hand_quantity);
        $this->assertSame(number_format($convertedCount * 480000, 2, '.', ''), $canStock->total_cost);

        $this->assertReconciles();
    }
}
