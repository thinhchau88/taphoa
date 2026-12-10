# Queue and Scheduler (Phase 11)

Notifications are delivered through the queue; payment expiry, provider status checks and alerts run from the scheduler. A stopped worker delays emails and Zalo messages but never affects orders, stock, payments or debt (see `architecture-diagrams/07-deployment.md`).

## 1. Queue

| Item | Setting |
|---|---|
| Driver | `database` (`QUEUE_CONNECTION=database`, table `jobs`) |
| `after_commit` | `true` for the database connection: a job is released only after the surrounding transaction commits, so a rolled-back business operation never sends a message |
| `retry_after` | 90 s (`DB_QUEUE_RETRY_AFTER`). Must stay longer than the slowest job; provider HTTP timeouts are 15–30 s |
| Failed jobs | `failed_jobs` (`QUEUE_FAILED_DRIVER=database-uuids`), pruned after 30 days by the scheduler |

### Running a worker

Development: `composer dev` already starts `queue:listen`.

Production (Linux, supervisor):

```ini
[program:taphoa-worker]
command=php /var/www/taphoa/artisan queue:work database --sleep=3 --tries=3 --timeout=60 --max-time=3600
autostart=true
autorestart=true
numprocs=1
user=www-data
stopwaitsecs=70
redirect_stderr=true
stdout_logfile=/var/www/taphoa/storage/logs/worker.log
```

Windows/XAMPP: run `php artisan queue:work database --sleep=3 --timeout=60 --max-time=3600` under a service manager (NSSM or Task Scheduler "restart on failure"). `--max-time` makes the worker exit hourly so the service manager restarts it; `queue:restart` is also scheduled daily so workers load deployed code.

After every deployment run `php artisan queue:restart`.

### Retry strategy

| Layer | Behaviour |
|---|---|
| Notification job | `notification.tries` attempts (default 5) with back-off `notification.backoff` (default 30 s, 2 min, 10 min, 30 min) in `config/notification.php`. Only retryable errors (timeout, 5xx, rate limit) consume retries; permanent errors (invalid phone, template not approved) are marked `FAILED` immediately. The log row records status, response, error and `retry_count` |
| `notifications:retry-failed` | Every 15 minutes re-queues retryable `FAILED` rows (at most `notification.max_total_retries`, default 8, in total) and `PENDING` rows stuck longer than `notification.stuck_after_minutes` (default 15 minutes, i.e. a lost queue job) |
| Manual resend | Admin → Nhật ký thông báo → *Gửi lại* (`notification.manage`) |
| Duplicate protection | `notification_logs.dedupe_key` is unique (type + channel + recipient + related id), so a retry or a repeated event never sends twice after a success |
| Failed jobs | A job that exhausts its tries writes the log row as `FAILED` and lands in `failed_jobs`. Inspect with `php artisan queue:failed`, retry with `php artisan queue:retry <uuid>` or `queue:retry all`, clear with `queue:flush` |

## 2. Scheduler

One cron entry is required:

```
* * * * * cd /var/www/taphoa && php artisan schedule:run >> /dev/null 2>&1
```

On Windows create a Task Scheduler task that runs `php.exe artisan schedule:run` every minute from the project folder.

Defined in `routes/console.php`. All tasks use `withoutOverlapping`. Times below are shop time (`Asia/Ho_Chi_Minh`); `schedule:list` shows UTC.

| Command | Frequency | Purpose |
|---|---|---|
| `payments:expire-pending` | every minute | Makes a last query to the provider, then marks overdue gateway payments `EXPIRED` and cancels still-pending unpaid orders, releasing reserved stock. If the provider is unreachable the payment stays `PENDING` and is retried on the next run |
| `payments:query-pending` | every 5 minutes | Asks MoMo/ZaloPay about open transactions that have not expired and applies the same settlement logic as a callback, to recover missed callbacks |
| `notifications:retry-failed` | every 15 minutes | Re-queues stuck `PENDING` notifications and retryable `FAILED` ones |
| `notifications:stock-alerts` | daily 06:00 | Email digest of low stock, near-expiry and expired batches (`notification.stock_alert_digest_enabled`) |
| `queue:prune-failed --hours=720` | daily 03:30 | Removes failed jobs older than 30 days |
| `queue:restart` | daily 04:00 | Workers pick up new code and release memory |

Not scheduled because the commands do not exist yet: purge of expired guest carts, expired idempotency keys and old login logs, report summaries and reconciliation checks (listed in `architecture.md` §7).

## 3. Operations checklist

1. Cron (or Task Scheduler) running `schedule:run` every minute.
2. At least one worker running; `php artisan queue:monitor` or the size of `jobs` shows backlog.
3. `php artisan queue:failed` is empty, or the entries are understood.
4. Check `storage/logs/payments-*.log` for callbacks rejected for signature or amount mismatch (manual review needed).
5. Admin → Nhật ký thông báo: filter by status `FAILED` and `SKIPPED` (the latter means an unconfigured channel).
6. Server clock synchronised; the application itself runs in UTC.

## 4. Environment variables

| Variable | Meaning |
|---|---|
| `QUEUE_CONNECTION` | `database` (default). Switch to `redis` for load without code changes |
| `DB_QUEUE_RETRY_AFTER` | Seconds before a reserved job is released again (default 90) |
| `QUEUE_FAILED_DRIVER` | `database-uuids` (default) |
| `MAIL_*` | Outgoing mail; see [email-integration.md](email-integration.md) |
| `MOMO_*`, `ZALOPAY_*`, `ZALO_*` | Provider credentials; see their integration documents |
