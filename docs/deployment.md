# Deployment Guide

Target: one Linux server (Ubuntu 22.04/24.04), Nginx + PHP-FPM 8.2+, MySQL 8.0+, Supervisor, HTTPS. The architecture is a single Laravel monolith plus a queue worker and a scheduler (see [architecture-diagrams/07-deployment.md](architecture-diagrams/07-deployment.md)).

> **Status:** this procedure has not been executed on a real production server. It is derived from the code and the Laravel deployment model; follow it first on a staging server.

## 1. Server prerequisites

- PHP 8.2+ with `bcmath intl mbstring pdo_mysql openssl fileinfo gd curl xml zip`; OPcache enabled.
- MySQL 8.0+ (utf8mb4 / `utf8mb4_unicode_ci`). Development ran on MariaDB 10.4; **the migrations and tests have not been run on MySQL 8** — do so on staging before go-live.
- Composer 2.x, Node 20+ (build only; may be done in CI).
- Nginx, Supervisor, cron, certbot (or another TLS source).

## 2. First deployment

```bash
cd /var/www && git clone <repo> taphoa && cd taphoa
git checkout <release-tag>
composer install --no-dev --optimize-autoloader
cp .env.example .env && nano .env            # see environment-configuration.md
php artisan key:generate --force
npm ci && npm run build                       # or copy public/build from CI
php artisan migrate --force
php artisan db:seed --force                  # reference data (see §3)
php artisan storage:link
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
```

`php artisan route:cache` must succeed; if a closure route breaks it, fix before deploying.

### 3. Seeding and the default administrator — **do before opening the site**

`DatabaseSeeder` seeds reference data (warehouse, price lists, customer groups, settings, roles/permissions, units, payment methods, storefront content) **and** `AdminSeeder`, which creates `admin@taphoa.local` with the **publicly known password `Admin@123456`**. Immediately after seeding:

1. Log in at `/admin/login`, change the password (or create a real super admin and deactivate this one).
2. Never leave the default account active on a public server.

`CatalogDemoSeeder`/`ProductSeeder` are demo data; do not run them in production.

## 4. Web server (Nginx)

```nginx
server {
    listen 443 ssl http2;
    server_name shop.example.vn;
    root /var/www/taphoa/public;
    index index.php;
    ssl_certificate     /etc/letsencrypt/live/shop.example.vn/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/shop.example.vn/privkey.pem;
    client_max_body_size 8M;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
    location ~ /\.(?!well-known) { deny all; }
}
server { listen 80; server_name shop.example.vn; return 301 https://$host$request_uri; }
```

Gateway callbacks (`/webhooks/...`, see [momo-integration.md](momo-integration.md)) must be reachable over public HTTPS without redirects that drop POST bodies.

## 5. Queue worker and scheduler

Supervisor program and details: [queue-and-scheduler.md](queue-and-scheduler.md). Cron (one line, runs every scheduled command: payment expiry, gateway status query, notification retry, stock alerts, pruning):

```
* * * * * www-data cd /var/www/taphoa && php artisan schedule:run >> /dev/null 2>&1
```

Check: `php artisan schedule:list`, `php artisan queue:failed`.

## 6. Updating (routine release)

```bash
php artisan down --retry=60
git fetch && git checkout <new-tag>
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force          # additive migrations only; take a DB backup first
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
php artisan queue:restart            # workers load the new code
php artisan up
```

### Migration strategy

- Always back up the database immediately before `migrate` ([backup-and-recovery.md](backup-and-recovery.md)).
- Migrations are forward-only (`down()` is not relied upon). Roll back a bad release by restoring the pre-release backup and the previous tag.
- Permission additions for existing databases: re-run `php artisan db:seed --class=RolePermissionSeeder --force` (idempotent; applies the `PHASE_10_GRANTS` top-up). Settings additions: `db:seed --class=SettingSeeder --force`.

## 7. Post-deploy smoke test

1. `GET /health` → JSON ok with database up; `GET /up` → 200.
2. Storefront home, catalog, product page render; images load.
3. Admin login works; dashboard loads.
4. Place a test COD order, see it in admin, cancel it (stock released).
5. `php artisan schedule:list` shows the entries; `storage/logs` receives entries and is writable.
6. With sandbox keys only: MoMo/ZaloPay payment and callback (not yet verified against real providers).

## 8. Monitoring and error reporting

| Need | Current state | Recommendation |
|---|---|---|
| Liveness | `/up`, `/health` | External uptime monitor (e.g. UptimeRobot) on `/health` |
| Logs | Daily files in `storage/logs`, separate business log channel | Ship to a log service or `logrotate`; alert on `ERROR` |
| Exceptions | Written to the log only | Add Sentry/Bugsnag/Flare (not integrated) |
| Queue | `failed_jobs`, `notification_logs` (admin screen) | Alert when `failed_jobs` > 0 or oldest job age grows |
| Scheduler | none | Heartbeat/cron monitor (not integrated) |
| Backups | none automatic | Cron + success alert ([backup-and-recovery.md](backup-and-recovery.md)) |

## 9. Rollback

1. `php artisan down`.
2. `git checkout <previous-tag>`, `composer install --no-dev`, rebuild assets, restore the pre-release DB backup (data created since is lost: export first if needed).
3. Re-cache, `queue:restart`, `php artisan up`.

## 10. SSL

Certbot (`certbot --nginx -d shop.example.vn`) with auto-renewal; set `APP_URL=https://…`, `SESSION_SECURE_COOKIE=true`; enable HSTS only after HTTPS is confirmed stable. Payment providers require HTTPS callback URLs.

## 11. Production checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, unique `APP_KEY`
- [ ] Default admin password changed / account disabled
- [ ] DB user is least-privilege; DB not exposed publicly
- [ ] HTTPS + secure cookies; HTTP→HTTPS redirect
- [ ] `storage` and `bootstrap/cache` writable, `.env` 640, `public/storage` link
- [ ] Config/route/view cached; OPcache on
- [ ] Worker under Supervisor; cron for scheduler
- [ ] Backups scheduled and one restore tested
- [ ] Mail configured and a test mail delivered
- [ ] Payment/Zalo credentials: sandbox verified before live
- [ ] Monitoring on `/health`; error reporting configured
- [ ] MySQL 8 staging run of migrations + test suite passed
