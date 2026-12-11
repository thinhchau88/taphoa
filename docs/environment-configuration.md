# Environment Configuration

Every setting lives in `.env` (never committed). `.env.example` lists all keys with safe defaults. Secrets (database password, payment keys, Zalo tokens) are **only** read from environment variables; nothing is stored in the repository or in the `settings` table.

## 1. Production baseline

```dotenv
APP_NAME="Tạp Hóa"
APP_ENV=production
APP_KEY=                      # php artisan key:generate --force (once; keep it, losing it invalidates sessions/encrypted data)
APP_DEBUG=false               # MUST be false: true leaks stack traces and config
APP_URL=https://shop.example.vn
APP_LOCALE=vi
SHOP_DISPLAY_TIMEZONE=Asia/Ho_Chi_Minh
SHOP_CURRENCY=VND

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=warning             # debug is too verbose / may log more data than needed
LOG_DAILY_DAYS=30
LOG_BUSINESS_DAYS=90

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=taphoa
DB_USERNAME=taphoa_app        # least privilege user, not root
DB_PASSWORD=<strong secret>
DB_CHARSET=utf8mb4
DB_COLLATION=utf8mb4_unicode_ci

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true    # HTTPS only (set when SSL is on)
CACHE_STORE=database          # file/redis also fine
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local

MAIL_MAILER=smtp  MAIL_HOST=...  MAIL_PORT=587  MAIL_USERNAME=...  MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=no-reply@example.vn   MAIL_FROM_NAME="${APP_NAME}"
```

> Verify against the current `config/session.php` before go-live: if a key such as `SESSION_SECURE_COOKIE` is not read there, set the equivalent in the config. See [security-audit.md](security-audit.md) for the cookie/session findings.

## 2. Key reference

| Group | Keys | Notes |
|---|---|---|
| Application | `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`, `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_MAINTENANCE_DRIVER`, `BCRYPT_ROUNDS` | `APP_URL` must be the public HTTPS URL: it is used in emails and gateway callback/redirect URLs |
| Shop | `SHOP_DISPLAY_TIMEZONE`, `SHOP_CURRENCY` | Data is stored in UTC and displayed in this zone |
| Logging | `LOG_CHANNEL`, `LOG_STACK`, `LOG_LEVEL`, `LOG_DAILY_DAYS`, `LOG_BUSINESS_DAYS` | `storage/logs/` must be writable and rotated |
| Database | `DB_*` | MySQL 8.0+ is the target engine |
| Session / cache / queue | `SESSION_*`, `CACHE_STORE`, `QUEUE_CONNECTION` | Queue worker required for emails/Zalo (see [queue-and-scheduler.md](queue-and-scheduler.md)) |
| Mail | `MAIL_*` | See [email-integration.md](email-integration.md) |
| MoMo | `MOMO_PARTNER_CODE`, `MOMO_ACCESS_KEY`, `MOMO_SECRET_KEY`, `MOMO_ENDPOINT`, `MOMO_REQUEST_TYPE` | Sandbox endpoint by default. Empty keys disable the gateway. See [momo-integration.md](momo-integration.md) |
| ZaloPay | `ZALOPAY_APP_ID`, `ZALOPAY_KEY1`, `ZALOPAY_KEY2`, `ZALOPAY_ENDPOINT` | See [zalopay-integration.md](zalopay-integration.md) |
| Zalo ZNS | `ZALO_OA_ID`, `ZALO_APP_ID`, `ZALO_APP_SECRET`, `ZALO_OA_ACCESS_TOKEN`, `ZALO_OA_REFRESH_TOKEN` | See [zalo-integration.md](zalo-integration.md) |
| Vite | `VITE_APP_NAME` | Build-time only |

Operational (non-secret) settings such as bank account, transfer prefix and notification toggles are edited in the admin UI (Cài đặt) and stored in `settings`.

## 3. Rules

1. `.env` permissions `640`, owned by the deploy user; never in the web root listing, never in backups shared outside the team.
2. After editing `.env` in production run `php artisan config:cache` (config is cached; `.env` is not read at runtime when cached).
3. Use different keys for staging and production; use provider **sandbox** credentials everywhere except production.
4. Rotating `APP_KEY` logs everyone out and invalidates encrypted values; plan it.
5. Switching to live MoMo/ZaloPay/Zalo values must be preceded by a sandbox end-to-end run (not yet performed, see PROJECT_PROGRESS).
