<?php

/**
 * Prints the distinct SQL statements (with counts) one GET issues, to see where per-row queries come from.
 *   DB_DATABASE=taphoa_perf php database/perf/statements.php /san-pham [admin|customer]
 */

declare(strict_types=1);

use App\Modules\Admin\Models\Admin;
use App\Modules\Customer\Models\Customer;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

if (! str_ends_with((string) DB::connection()->getDatabaseName(), '_perf')) {
    fwrite(STDERR, "Refusing: database name must end in _perf.\n");
    exit(1);
}

$url = $argv[1] ?? '/';
$guard = $argv[2] ?? 'none';
if ($guard === 'admin') {
    Auth::guard('admin')->setUser(Admin::query()->where('email', 'admin@taphoa.local')->firstOrFail());
    Auth::shouldUse('admin');
} elseif ($guard === 'customer') {
    Auth::guard('customer')->setUser(Customer::query()->findOrFail(2));
    Auth::shouldUse('customer');
}

$kernel = $app->make(HttpKernel::class);
$kernel->handle(Request::create('/health')); // warm-up
$seen = [];
DB::listen(function ($q) use (&$seen): void {
    $key = preg_replace('/\s+/', ' ', preg_replace('/\b\d+\b|\'[^\']*\'/', '?', $q->sql));
    $seen[$key] = ($seen[$key] ?? 0) + 1;
});
$response = $kernel->handle(Request::create($url, 'GET'));
echo 'HTTP '.$response->getStatusCode()."\n";
arsort($seen);
echo array_sum($seen).' queries, '.count($seen)." distinct\n";
foreach ($seen as $sql => $n) {
    echo sprintf("%4d  %s\n", $n, mb_substr($sql, 0, 230));
}
