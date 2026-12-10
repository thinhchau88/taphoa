# Installation and Development Setup

How to get the project running on a development machine, and the conventions set up in Phase 3.

## 1. Versions

| Component | Chosen | Why |
|---|---|---|
| PHP | 8.2.12 (XAMPP) | Installed on the development machine. |
| Laravel | 12.x (12.75 at install) | Latest major that supports PHP 8.2. Laravel 13 needs PHP 8.3. |
| Database | MySQL 8.0+ (target) | Confirmed project decision. See §3 for the current development database. |
| Composer | 2.x | The machine has 2.3.10; the project was created with a current Composer. 2.3.10 can still install dependencies, but updating it is recommended. |
| Node.js / npm | 22 / 10 | For Vite. |
| Tests | PHPUnit 11 | Ships with Laravel. |
| Code style | Laravel Pint | Laravel preset. |
| Static analysis | Larastan 3 (PHPStan), level 6 | |
| Admin UI | Tabler 1.x (Bootstrap 5, MIT) | Proposed in Phase 1 and 2; bundled through npm, no CDN. |
| Fonts | Be Vietnam Pro, Barlow Condensed (prices) | Full Vietnamese support; self-hosted through npm. |
| Icons | Tabler Icons (web font, MIT) | Same family in storefront and admin. |
| DOM library | jQuery 3 | Fixed by the project stack. |

Required PHP extensions: `bcmath`, `intl`, `mbstring`, `pdo_mysql`, `openssl`, `fileinfo`, `gd`, `ctype`, `dom`, `tokenizer`, `xml`, `curl`, `zip`. All are enabled in the XAMPP installation; `bcmath`, `intl` and `pdo_mysql` are also declared in `composer.json`.

## 2. First-time setup

```bash
# 1. PHP dependencies
composer install

# 2. Environment file
cp .env.example .env
php artisan key:generate
#    then edit .env: DB_USERNAME, DB_PASSWORD (and DB_PORT if not 3306)

# 3. Databases (once)
#    CREATE DATABASE taphoa      CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
#    CREATE DATABASE taphoa_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

# 4. Tables and reference data
php artisan migrate --seed

# 5. Front-end
npm install
npm run build          # or: npm run dev   while developing

# 6. Run
php artisan serve      # http://localhost:8000
```

`composer setup` runs steps 1, 2 (copy + key), 4 and 5 in one go.

`composer dev` starts the web server, the queue worker and Vite together.

## 3. Database notes

- **Target engine is MySQL 8.** The development machine currently runs the database bundled with XAMPP, which is **MariaDB 10.4**, not MySQL. Phase 3 was built and validated against it. The migrations use only features both engines share (InnoDB, stored generated columns, check constraints, `utf8mb4_unicode_ci`), and `DB_CONNECTION` stays `mysql`.
- Before the inventory and order phases, install MySQL 8 and re-run `php artisan migrate:fresh --seed` and the test suite against it. Row-locking behaviour and JSON columns differ between the engines and must be verified on the production engine.
- The connection pins the session time zone to UTC (`config/database.php`), so `NOW()` never depends on the server's setting.
- Tables are InnoDB, `utf8mb4` / `utf8mb4_unicode_ci`.

### Tables created in Phase 3

| Migration | Table | Purpose |
|---|---|---|
| `0001_01_01_000000` | `sessions` | Framework: database sessions |
| `0001_01_01_000001` | `cache`, `cache_locks` | Framework: database cache |
| `0001_01_01_000002` | `jobs`, `job_batches`, `failed_jobs` | Framework: database queue |
| `2026_12_05_000100` | `settings` | Typed key-value configuration |
| `2026_12_05_000110` | `audit_logs` | Record of administrative changes |
| `2026_12_05_000120` | `idempotency_keys` | Results of idempotent write requests |
| `2026_12_05_000130` | `document_sequences` | Counters for document codes |
| `2026_12_05_000200` | `warehouses` | The store's warehouse |
| `2026_12_05_000300` | `price_lists` | Price lists (needed by customer groups) |
| `2026_12_05_000310` | `customer_groups` | RETAIL and WHOLESALE |

Migration file names carry the order: `000100`–`000199` shared and settings, `000200`–`000299` inventory foundation, `000300`–`000399` pricing and customers. Later phases continue the numbering so a table is always created after the tables it references.

`price_lists` is included because `customer_groups.default_price_list_id` is a mandatory foreign key. The columns `settings.updated_by_admin_id` and `price_lists.created_by_admin_id` exist without a foreign key for now; the key is added by the migration that creates `admins`.

### Seeded data

| Seeder | Rows |
|---|---|
| `WarehouseSeeder` | Default warehouse `MAIN` |
| `PriceListSeeder` | `RETAIL` (base list), `WHOLESALE` |
| `CustomerGroupSeeder` | `RETAIL` (registration default → RETAIL list), `WHOLESALE` (→ WHOLESALE list) |
| `SettingSeeder` | Store profile placeholders, order, shipping, inventory and receipt defaults |

Seeders are idempotent and never overwrite values edited later. The store name is seeded as the placeholder "Tạp Hóa" until the real name is decided.

## 4. Environment variables

| Variable | Meaning |
|---|---|
| `APP_LOCALE=vi` | Interface language. English is the fallback. |
| `SHOP_DISPLAY_TIMEZONE=Asia/Ho_Chi_Minh` | Time zone for display and for cutting business days. |
| `SHOP_CURRENCY=VND` | Currency code. Precision and format are in `config/shop.php`. |
| `DB_*` | Database connection. |
| `LOG_STACK=daily`, `LOG_DAILY_DAYS` | Application log, one file per day. |
| `LOG_BUSINESS_DAYS=90` | Retention of the payment and inventory logs. |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | All `database` by default. |

The application time zone is fixed to UTC in `config/app.php` and is deliberately not configurable.

**Never commit `.env`.** It is listed in `.gitignore`; `.env.example` holds no credentials.

## 5. Time zone handling

- Stored and computed: **UTC** (application, database session, all `DATETIME` columns).
- Shown to users: **Asia/Ho_Chi_Minh**, through `App\Shared\Support\BusinessTime` — in PHP `formatDateTime()`, in Blade `@datetime` / `@date`, in JavaScript `shop.formatDateTime()`.
- Business dates (the day a sale or payment belongs to) are computed in the display time zone by `BusinessTime::businessDate()` and stored as `DATE` columns, so reports do not convert time zones in SQL. To filter a UTC timestamp column by local dates, use `BusinessTime::utcRangeForDates()`.

## 6. Testing

```bash
composer test                     # all suites
php artisan test --testsuite=Unit
php artisan test --testsuite=Feature
php artisan test --testsuite=Architecture
```

- Tests run against the MySQL database `taphoa_test` (set in `phpunit.xml`), not SQLite, because locking and constraints must behave as in production. The database is migrated automatically.
- `tests/Architecture/ModuleBoundaryTest.php` fails if a module reaches into another module's internals, if the shared kernel references a module, or if a module directory is not registered in `config/modules.php`.

## 7. Code quality

```bash
composer format          # apply code style
composer format:check    # verify only
composer analyse         # Larastan level 6
composer check           # style + analysis + tests (run before every commit)
```

## 8. Logging conventions

| Channel | File | Use |
|---|---|---|
| default (`stack` → `daily`) | `storage/logs/laravel-YYYY-MM-DD.log` | Errors and general application events |
| `payments` | `storage/logs/payments-YYYY-MM-DD.log` | Payment attempts, gateway callbacks, refunds |
| `inventory` | `storage/logs/inventory-YYYY-MM-DD.log` | Reconciliation results, conversions, anomalies |

- Every request gets an id (`X-Request-Id` header, generated if absent). It is attached to every log line and to audit rows, so one request can be traced end to end.
- Log identifiers and amounts, never passwords, tokens, gateway secrets or full payment payloads.
- Use `Log::channel('payments')->info('message', ['order_id' => ...])`.

## 9. Error handling conventions

| Situation | What to do | What the user gets |
|---|---|---|
| Invalid input | Form Request validation | Field messages (422 JSON for AJAX, redirect back for forms) |
| Business rule broken (no stock, price changed, credit not allowed) | Throw `App\Shared\Exceptions\BusinessException` or a subclass with a stable code | Page request: redirect back with a flash error. AJAX: `{ success: false, message, code, errors }` with status 422 |
| Not allowed | Policy / Gate | 403 |
| Unexpected failure | Let it bubble | Logged with the request id; generic 500 page |

Business exceptions are not written to the error log. Successful AJAX responses use `App\Shared\Http\ApiResponse::success()`.

## 10. Front-end structure

| Bundle | Entry files | Used by |
|---|---|---|
| Storefront | `resources/css/storefront/app.css`, `resources/js/storefront/app.js` | `<x-layouts.storefront>` |
| Admin | `resources/css/admin/app.css`, `resources/js/admin/app.js` | `<x-layouts.admin>` |

Shared JavaScript is in `resources/js/shared` (`http.js`: jQuery AJAX setup and error messages; `format.js`: money and date formatting matching the server).

Shared Blade components:

| Storefront (`<x-storefront.*>`) | Admin (`<x-admin.*>`) |
|---|---|
| `breadcrumb`, `alert`, `flash`, `button`, `input`, `select`, `textarea`, `checkbox`, `table`, `modal` | `page-header`, `alert`, `flash`, `card`, `button`, `input`, `select`, `textarea`, `checkbox`, `table`, `modal` |

Each component file starts with a comment showing how to use it. Live examples: `/ui-kit/storefront` and `/ui-kit/admin` (available only when `APP_ENV` is `local` or `testing`).

Menus are declared in `config/navigation.php`. An entry whose route does not exist yet is shown greyed out, so the planned structure is visible while modules are still being built.

## 11. Adding to a module

1. Put code under `app/Modules/<Name>/` following the folders in [architecture.md](architecture.md) §3.
2. Routes: create `Routes/storefront.php`, `Routes/admin.php`, `Routes/pos.php` or `Routes/webhook.php`. They are mounted automatically with the prefix and middleware defined in `config/modules.php`.
3. Bindings, listeners, policies: create `Providers/<Name>ServiceProvider.php`. It is registered automatically.
4. Migrations go in `database/migrations` with the next number in the module's range.
5. Views go in `resources/views/<storefront|admin|pos>/<module>/`.

## 12. Troubleshooting (Windows / XAMPP)

- **"could not find driver"** — enable `extension=pdo_mysql` in `C:\xampp\php\php.ini`.
- **Connection refused** — start MySQL in the XAMPP control panel.
- **Styles missing** — run `npm run build`, or keep `npm run dev` running.
- **Stale configuration** — `php artisan config:clear`.
