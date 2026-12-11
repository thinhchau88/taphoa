<?php

/**
 * In-process page measurement: runs each GET route through the real HTTP kernel
 * (middleware, controller, services, Blade) against a *_perf database, counting
 * SQL statements and timing wall clock + SQL time.
 *
 *   DB_DATABASE=taphoa_perf php database/perf/measure.php [repeats=5] [filter-substring]
 *
 * Output is a markdown table. min / median / max are over the repeats; the first
 * request of the process is a discarded warm-up. Not a substitute for the HTTP
 * load test (no web server, no network); it isolates application + database cost.
 */

declare(strict_types=1);

use App\Modules\Admin\Models\Admin;
use App\Modules\Customer\Models\Customer;
use App\Modules\Report\Services\ReportCatalog;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

$database = (string) DB::connection()->getDatabaseName();
if (! str_ends_with($database, '_perf')) {
    fwrite(STDERR, "Refusing to run against '{$database}': name must end in _perf.\n");
    exit(1);
}

$repeats = (int) ($argv[1] ?? 5);
$filter = $argv[2] ?? '';

$admin = Admin::query()->where('email', 'admin@taphoa.local')->firstOrFail();
$customer = Customer::query()->where('id', 2)->firstOrFail();

$from = gmdate('Y-m-d', time() - 365 * 86400);
$to = gmdate('Y-m-d');
$range = "from={$from}&to={$to}";

/** @var list<array{0: string, 1: string, 2: string}> $targets [label, guard, url] */
$targets = [
    ['storefront home', 'none', '/'],
    ['catalog list (page 1)', 'none', '/san-pham'],
    ['catalog list (page 50)', 'none', '/san-pham?page=50'],
    ['catalog filter category', 'none', '/san-pham?category_id=3'],
    ['catalog search q=sua', 'none', '/san-pham?q=sua'],
    ['catalog sort price_asc', 'none', '/san-pham?sort=price_asc'],
    ['product detail', 'none', '/san-pham/sp-100'],
    ['cart', 'customer', '/gio-hang'],
    ['checkout page', 'customer', '/thanh-toan'],
    ['account orders', 'customer', '/account/orders'],
    ['admin dashboard', 'admin', '/admin'],
    ['admin orders', 'admin', '/admin/orders'],
    ['admin orders q=code', 'admin', '/admin/orders?q=DH00025000'],
    ['admin orders q=phone', 'admin', '/admin/orders?q=0900'],
    ['admin orders date range', 'admin', "/admin/orders?from={$from}&to={$to}&status=COMPLETED"],
    ['admin customers', 'admin', '/admin/customers'],
    ['admin customers q=name', 'admin', '/admin/customers?q=nguyen'],
    ['admin customers q=phone', 'admin', '/admin/customers?q=0901'],
    ['admin products', 'admin', '/admin/products'],
    ['admin products q=sua', 'admin', '/admin/products?q=sua'],
    ['admin inventory', 'admin', '/admin/inventory'],
    ['admin inventory batches', 'admin', '/admin/inventory/batches'],
    ['admin inventory transactions', 'admin', '/admin/inventory/transactions'],
    ['admin inventory alerts', 'admin', '/admin/inventory/alerts'],
    ['admin payments', 'admin', '/admin/payments'],
    ['admin credit', 'admin', '/admin/credit'],
    ['admin notifications', 'admin', '/admin/notifications'],
    ['admin bank-transactions', 'admin', '/admin/bank-transactions'],
    ['admin promotions', 'admin', '/admin/promotions'],
    ['admin promotions create', 'admin', '/admin/promotions/create'],
    ['admin goods-receipts', 'admin', '/admin/goods-receipts'],
    ['admin goods-receipts create', 'admin', '/admin/goods-receipts/create'],
    ['admin stock-adjustments', 'admin', '/admin/stock-adjustments'],
    ['admin price-lists', 'admin', '/admin/price-lists'],
    ['admin purchase-orders', 'admin', '/admin/purchase-orders'],
    ['admin featured', 'admin', '/admin/featured'],
    ['pos index', 'admin', '/pos'],
    ['pos products (no q)', 'admin', '/pos/products'],
    ['pos products q=sua', 'admin', '/pos/products?q=sua'],
    ['pos products barcode', 'admin', '/pos/products?q=8930000000100'],
    ['pos customers q=nguyen', 'admin', '/pos/customers?q=nguyen'],
];
foreach (array_keys(app(ReportCatalog::class)->all()) as $key) {
    $targets[] = ["report {$key}", 'admin', "/admin/reports/{$key}?{$range}"];
}

$kernel = $app->make(HttpKernel::class);
$slowThreshold = (float) (getenv('SLOW_MS') ?: 0);
$slow = [];
DB::listen(function ($q) use ($slowThreshold, &$slow): void {
    $GLOBALS['perfQueries']++;
    $GLOBALS['perfDbMs'] += $q->time;
    if ($slowThreshold > 0 && $q->time >= $slowThreshold && stripos(ltrim($q->sql), 'select') === 0) {
        $key = md5($q->sql);
        if (! isset($slow[$key]) || $slow[$key]['ms'] < $q->time) {
            $slow[$key] = ['ms' => $q->time, 'sql' => $q->sql, 'bindings' => $q->bindings, 'page' => $GLOBALS['perfPage'] ?? '', 'n' => ($slow[$key]['n'] ?? 0) + 1];
        } else {
            $slow[$key]['n']++;
        }
    }
});

$run = function (string $guard, string $url) use ($kernel, $admin, $customer): array {
    Auth::guard('admin')->logout();
    Auth::guard('customer')->logout();
    if ($guard === 'admin') {
        Auth::guard('admin')->setUser($admin);
        Auth::shouldUse('admin');
    } elseif ($guard === 'customer') {
        Auth::guard('customer')->setUser($customer);
        Auth::shouldUse('customer');
    }
    $GLOBALS['perfQueries'] = 0;
    $GLOBALS['perfDbMs'] = 0.0;
    $request = Request::create($url, 'GET', server: ['HTTP_ACCEPT' => 'text/html']);
    $t = hrtime(true);
    $response = $kernel->handle($request);
    $ms = (hrtime(true) - $t) / 1e6;
    $status = $response->getStatusCode();
    if ($status >= 500 && isset($response->exception)) {
        fwrite(STDERR, "[{$url}] ".get_class($response->exception).': '.substr($response->exception->getMessage(), 0, 300)."\n");
    }
    $bytes = strlen((string) $response->getContent());
    $kernel->terminate($request, $response);

    return [$status, $GLOBALS['perfQueries'], $GLOBALS['perfDbMs'], $ms, $bytes];
};

$run('none', '/health'); // warm-up, discarded

echo "| Page | HTTP | SQL queries | SQL ms (median) | wall ms min / median / max | KB |\n|---|---|---|---|---|---|\n";
foreach ($targets as [$label, $guard, $url]) {
    if ($filter !== '' && ! str_contains($label.' '.$url, $filter)) {
        continue;
    }
    $times = [];
    $sql = [];
    $status = 0;
    $queries = 0;
    $bytes = 0;
    $GLOBALS['perfPage'] = $label;
    try {
        for ($i = 0; $i < $repeats; $i++) {
            [$status, $queries, $dbMs, $ms, $bytes] = $run($guard, $url);
            $times[] = $ms;
            $sql[] = $dbMs;
        }
    } catch (Throwable $e) {
        echo "| {$label} | ERR | - | - | ".substr(str_replace(["\n", '|'], ' ', $e->getMessage()), 0, 80)." | - |\n";

        continue;
    }
    sort($times);
    sort($sql);
    $mid = intdiv(count($times), 2);
    printf(
        "| %s | %d | %d | %.0f | %.0f / %.0f / %.0f | %.0f |\n",
        $label, $status, $queries, $sql[$mid], $times[0], $times[$mid], $times[count($times) - 1], $bytes / 1024
    );
}

if ($slowThreshold > 0) {
    uasort($slow, fn (array $a, array $b): int => $b['ms'] <=> $a['ms']);
    echo "\n## SELECT statements >= {$slowThreshold} ms (slowest instance of each distinct statement)\n";
    foreach (array_slice($slow, 0, 40) as $entry) {
        printf("\n### %.0f ms, seen %d times, first on page: %s\n```sql\n%s\n-- bindings: %s\n", $entry['ms'], $entry['n'], $entry['page'], $entry['sql'], json_encode($entry['bindings'], JSON_UNESCAPED_UNICODE));
        try {
            $plan = DB::select('EXPLAIN '.$entry['sql'], $entry['bindings']);
            foreach ($plan as $row) {
                $r = (array) $row;
                printf("-- EXPLAIN id=%s %s table=%s type=%s key=%s rows=%s extra=%s\n", $r['id'], $r['select_type'], $r['table'] ?? '-', $r['type'] ?? '-', $r['key'] ?? 'NULL', $r['rows'] ?? '-', $r['Extra'] ?? '');
            }
        } catch (Throwable $e) {
            echo '-- EXPLAIN failed: '.substr($e->getMessage(), 0, 120)."\n";
        }
        echo "```\n";
    }
}
