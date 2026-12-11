<?php

/**
 * Notification throughput on a *_perf database, with no real mail or HTTP traffic.
 *
 *   DB_DATABASE=taphoa_perf php database/perf/queue.php [count=1000]
 *
 * Measures, for $count logs each:
 *   1. notify()           - dedupe lookup + log insert + dispatch (queue faked: no job rows)
 *   2. job, e-mail        - SendNotificationJob::handle against Mail::fake()
 *   3. job, Zalo ZNS      - SendNotificationJob::handle against Http::fake()
 *   4. real database queue - notify() with the `database` queue driver (inserts the jobs rows); the worker is
 *      then timed separately with `queue:work --stop-when-empty` (see docs/performance.md)
 * and prints jobs/second. Everything runs in one PHP process, so the numbers exclude worker boot
 * (~the cost of `php artisan queue:work` start) and include the local MariaDB round trips.
 */

declare(strict_types=1);

use App\Modules\Notification\DTOs\NotificationMessage;
use App\Modules\Notification\Enums\NotificationChannelCode;
use App\Modules\Notification\Enums\NotificationType;
use App\Modules\Notification\Jobs\SendNotificationJob;
use App\Modules\Notification\Models\NotificationLog;
use App\Modules\Notification\Services\NotificationService;
use App\Modules\Setting\Contracts\SettingReader;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = (string) DB::connection()->getDatabaseName();
if (! str_ends_with($database, '_perf')) {
    fwrite(STDERR, "Refusing to run against '{$database}': name must end in _perf.\n");
    exit(1);
}

$count = (int) ($argv[1] ?? 1000);
$tag = gmdate('His');

config([
    'services.zalo.access_token' => 'PERF_FAKE_TOKEN',
    'services.zalo.refresh_token' => null,
    'services.zalo.api_base' => 'https://zalo.invalid',
]);
DB::table('settings')->where('group', 'notification')->where('key', 'zalo_template_order_paid')->update(['value' => 'TPL-PERF']);
app(SettingReader::class)->flush();
Cache::forget('notification-zalo-access'); // no cached token from an earlier run

$data = ['order_code' => 'DH1', 'customer_name' => 'An', 'amount' => '100.000 ₫', 'status' => 'Đã thanh toán', 'date' => '01/01/2026', 'payment_method' => 'CASH'];
$message = fn (NotificationChannelCode $channel, int $i): NotificationMessage => new NotificationMessage(
    type: NotificationType::ORDER_PAID,
    channel: $channel,
    recipientType: 'CUSTOMER',
    recipient: $channel === NotificationChannelCode::EMAIL ? "perf{$i}@example.test" : sprintf('09%08d', $i),
    orderId: null,
    subject: 'Đơn hàng đã thanh toán',
    data: $data,
    dedupeKey: "perf-{$tag}-{$channel->value}-{$i}",
);

$rate = fn (int $n, float $ms): string => sprintf('%d in %.0f ms = %.0f/s (%.2f ms each)', $n, $ms, $n / ($ms / 1000), $ms / $n);
$service = app(NotificationService::class);
$ids = ['EMAIL' => [], 'ZALO' => []];

$realQueue = app('queue');
Queue::fake();
foreach ([NotificationChannelCode::EMAIL, NotificationChannelCode::ZALO] as $channel) {
    $t = hrtime(true);
    for ($i = 1; $i <= $count; $i++) {
        $ids[$channel->value][] = $service->notify($message($channel, $i));
    }
    echo "notify() {$channel->value}: ".$rate($count, (hrtime(true) - $t) / 1e6)."\n";
}
app()->instance('queue', $realQueue); // the real queue manager again
Queue::swap($realQueue);

$pending = NotificationLog::query()->whereIn('id', array_merge($ids['EMAIL'], $ids['ZALO']))->where('status', 'PENDING')->count();
echo "logs PENDING before delivery: {$pending} of ".(2 * $count)."\n";

Mail::fake();
$t = hrtime(true);
foreach ($ids['EMAIL'] as $id) {
    (new SendNotificationJob((int) $id))->handle($service);
}
$ms = (hrtime(true) - $t) / 1e6;
echo 'job e-mail (Mail::fake): '.$rate($count, $ms)."\n";

Http::fake(['*' => Http::response(['error' => 0, 'message' => 'Success', 'data' => ['msg_id' => 'x']], 200)]);
$t = hrtime(true);
foreach ($ids['ZALO'] as $id) {
    (new SendNotificationJob((int) $id))->handle($service);
}
$ms = (hrtime(true) - $t) / 1e6;
echo 'job Zalo ZNS (Http::fake): '.$rate($count, $ms)."\n";

$sent = NotificationLog::query()->whereIn('id', array_merge($ids['EMAIL'], $ids['ZALO']))->selectRaw('channel, status, count(*) c')->groupBy('channel', 'status')->get();
foreach ($sent as $row) {
    echo "  {$row->channel->value} {$row->status->value}: {$row->c}\n";
}

// Real queue driver: notify() now also inserts one `jobs` row per log; a worker drains them afterwards.
config(['queue.default' => 'database']);
DB::table('jobs')->delete();
$t = hrtime(true);
for ($i = 1; $i <= $count; $i++) {
    $service->notify($message(NotificationChannelCode::EMAIL, $count + $i));
}
echo 'notify() + enqueue on database queue: '.$rate($count, (hrtime(true) - $t) / 1e6)."\n";
echo 'jobs table rows now: '.DB::table('jobs')->count()."\n";
echo "drain with: MAIL_MAILER=array php artisan queue:work --stop-when-empty --queue=default\n";
