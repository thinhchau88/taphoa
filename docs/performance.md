# Performance (Phase 12 §5)

Only numbers measured in this phase are listed under **Measurements**. Anything not measured is under **Not measured / limits**. Advice is kept separate under **Recommendations**.

## 1. Setup

| Item | Value |
|---|---|
| Database engine | MariaDB 10.4.32 (XAMPP). **Not MySQL 8** – plans/timings may differ on MySQL 8. |
| Scratch DB | `taphoa_perf` (utf8mb4 / utf8mb4_unicode_ci). The `taphoa` dev DB was never touched. |
| Measurement instance | Private `mysqld` on `127.0.0.1:3399`, `innodb_buffer_pool_size=1G`, `innodb_log_file_size=128M`, `innodb_flush_log_at_trx_commit=2`. |
| Shared XAMPP server | `innodb_buffer_pool_size=16M`. With ~200 MB of perf data it thrashed and was noisy (same queries 20–50× slower, e.g. order list 407–1,076 ms), so **all timings below come from the private 1 GB instance**. |
| PHP | 8.2.12 CLI, opcache **off** by default in this XAMPP (`;zend_extension=opcache`). |
| Machine | One Windows 10 dev box; DB, PHP and load generator share it. |
| Test DB | `taphoa_test_perf` (RefreshDatabase). |

Scripts (not wired into `DatabaseSeeder`, refuse any DB not ending `_perf`):
`database/perf/seed.php`, `seed-extras.php`, `measure.php` (in-process HTTP kernel; SQL count/ms, wall min/median/max), `explain.php` (31 hot-path statements, EXPLAIN + min/median/max), `statements.php`, `queue.php`.
Seed time on the private instance: migrate 36 s, seed 67 s.

### Data volumes
categories 20 · products 5,000 · variants 5,000 · variant units 10,000 · barcodes 10,000 · price_list_items 20,500 (2 price lists) · inventory batches / balances / stocks 10,000 each · customers 5,000 (+walk-in) · addresses 5,000 · inventory_transactions 100,000 · orders 50,000 · order_items 100,218 · allocations 100,218 · payments 44,933 · credit accounts 2,000 · debts 2,000 · credit_transactions 2,000 · notification_logs 5,000 · bank_transactions 2,000 · promotions 50.

Seed artefact: carton units carry zero stock, so "low stock" returns 5,000 rows.

## 2. Measurements

### 2.1 N+1 / query counts
`tests/Support/CountsQueries.php` (`DB::listen`) + `tests/Feature/Performance/QueryCountTest.php` request each page with 2 then 25 rows and assert the count does not grow with page size (explicit per-row allowance where pricing/stock lookups are inherently per-card). Final run: **14 tests passed, 64 assertions** (`tests/Feature/Performance`).

| Page / action | Before | After |
|---|---|---|
| Storefront home (5,000 products) | 14,539 queries (loaded & priced the whole catalogue twice) | 89–91 queries, ~170 ms |
| Catalog page 1 (12 cards, default sort) | whole catalogue priced | 62 queries, ~114 ms |
| Admin products list (test, 2→25 rows) | 11→34 queries | paginated (20/page), constant; 69 ms |
| Admin promotions list (test, 2→25) | 7→53 | 2 queries for targets/groups regardless of rows (`PromotionMapper::mapMany`) |
| POS product search (test) | 50→311 | capped at 40 items; ~279 queries / 360–380 ms |
| POS customer search (test) | 9→31 | capped; 51 queries / 51 ms |
| POS barcode scan | – | 18 queries, 55 ms |

Not fixed (financial/inventory logic deliberately untouched, documented only):
- Catalog **price sort** or price/attribute filter: 14,433 queries, **17.7 s** (prices every product; linear in catalogue).
- Cart with 20 lines: 405 queries, ~396 ms; checkout 413 queries, ~440 ms (≈20 queries per line: product graph load, pricing, warehouse, availability).
- Pricing costs 3 queries per card (customer groups, price lists, price list items).

### 2.2 EXPLAIN / hot paths (median ms, 50k orders, 1 GB pool)
Already index-served (≤1 ms): barcode scan 0.58 · price resolution 0.66 · FEFO candidates 0.66 · stock IN-list 0.76 · customer order history 0.97 · repayment allocation 0.67 · gateway callback/idempotency ~0.5.
Other: category listing 3.3 · customer search 1.5 (6.2 incl. address) · product search `search_name LIKE` 12.2 (25.6 with sku/barcode EXISTS) · inventory stocks list 62 · batch balances 56 · report revenue year 110 / month 11 · payments year 74 · product sales year 377 / month 33.

**Index migration** `2026_12_12_000900_add_performance_indexes.php` adds a single index, `idx_orders_ordered_at` (docs referred to `placed_at`, the real column is `ordered_at` and had no standalone index). EXPLAIN before: `ALL` + filesort.

| Statement | Before | After |
|---|---|---|
| Admin orders default list | 24.3 ms | 1.0 ms |
| Date range + status | 32.2 ms | 1.3 ms |
| Filter by payment_status | 13.6 ms | 1.7 ms |
| Dashboard "orders today" | 22.9 ms | 0.9 ms |
| Admin orders page (end to end) | 88 ms | 62 ms |
| Orders by date range page | 123 ms | 69–80 ms |

Side effect found and mitigated: with the new index the optimizer walked it for the `LIKE '%x%'` text search (statement 54 → 177 ms). `OrderService::filteredQuery` now orders text searches by `ordered_at + 0 desc, id desc` to keep the optimizer off the index (page level ~131 → ~146 ms; same newest-first order, covered by `test_order_search_keeps_newest_first_ordering`). The `+ 0` ordering is a MariaDB-10.4 observation; re-check on MySQL 8.

### 2.3 Dashboard and reports (private instance)
Dashboard 133 → 104 ms. Reports over a full-year range: product-sales 1.69 s, category-sales 1.57 s, movements 1.09 s, payments 0.53 s, revenue 0.34 s (others 0.3–1.7 s). Each report page executes its grouped query three times (rows, count, totals).

### 2.4 Product search
Accent-folded `search_name LIKE '%…%'` over 5,000 products: 12.2 ms median (25.6 ms with sku/barcode EXISTS). A leading-wildcard LIKE cannot use a B-tree index, so cost is linear in products; only 5,000 were tested.

### 2.5 Pagination audit (grep)
Paginated/limited: admin orders (20, max 100), customers (20), notifications (30), bank transactions (20), report runner (50, chunked exports), payments/credit/inventory transaction lists (limit), and now admin products (20), storefront catalog (SQL paging), home (8+8), related products, POS products/customers (limit×2 fetch).
Still **unbounded** `->get()` (measured on 10,000 units): `listAllSellableUnits` (8 admin pages), `InventoryQueryService::listStocks/listBatchBalances/lowStockAlerts/expiryAlerts`, `ProductService::listAdmin` (promotion picker, featured page), `CustomerService::listAll` without limit (Credit page). Resulting page times: inventory 4.0 s (7 MB HTML), batches 6.3 s (8.8 MB), transactions 2.6–2.8 s, alerts 3.0 s, credit 2.8 s, promotions create 4.3 s, goods-receipts create 2.7 s, stock-adjustments 5.0 s, featured 4.2 s. Cause is Eloquent hydration of 10k units (2.7–3.0 s; selecting fewer columns gave no gain) plus a 10k-option `<select>`. **Not fixed** (needs AJAX-select/pagination UI work).

### 2.6 Assets (`vite build` into a scratch dir; `public/build` untouched)
Storefront CSS 263 KB / 53.8 KB gzip · admin CSS 1,012 KB / 145.5 KB gzip · storefront JS 1.02 KB (+ shared chunk 88.95 KB / 31.9 KB gzip) · admin JS 207.9 KB / 62.6 KB gzip · fonts 940 KB woff2 (64 files) + 164 KB woff; Tabler icon font split into 49 woff2 subsets (711 KB on disk) with `unicode-range`. Build time ~4.3 s. Browser-side download of only the used subsets was not measured.
Changes: `loading="lazy" decoding="async"` on catalog card images, home card images and wide banner. Hero slider, tile banners and product-detail main image untouched; no width/height added (image sizes unknown).

### 2.7 Cache review (no measurement)
`RolePermissionService::permissionsForAdmin` – `remember` with TTL, invalidated by `forgetAdminPermissions`. Settings – `rememberForever`, invalidated by `flush()`. `Cache::lock` for notification delivery and Zalo token refresh; Zalo tokens in `Cache::put`. Dashboard, reports and all financial figures are uncached by design. Store is the `database` driver per `.env.example`.

### 2.8 Queue throughput (1,000 logs each, single PHP process, private DB, `Mail::fake` / `Http::fake`)
| Step | Rate |
|---|---|
| `notify()` e-mail (Queue::fake) | 450/s (2.22 ms each) |
| `notify()` Zalo | 389/s (2.57 ms) |
| `SendNotificationJob::handle` e-mail | 197/s (5.08 ms) |
| `handle` Zalo | 134/s (7.45 ms) |
| `notify()` + enqueue on real database queue | 240/s (4.17 ms) |
| `queue:work --stop-when-empty` draining 1,000 jobs (`MAIL_MAILER=array`) | 18.4 s wall ≈ 54 jobs/s; 0 failed_jobs |

The drain was over rows from several runs sharing `notification_logs` (final statuses included SKIPPED/FAILED rows from the Zalo/dedupe test paths), so treat it as an order-of-magnitude figure.

### 2.9 HTTP load test
Setup: ApacheBench 2.3 (`C:/xampp/apache/bin/ab.exe`), my own Apache 2.4.58 (mod_php 8.2.12, 32 threads) on `127.0.0.1:8099`, perf DB on the private instance, `database` session/cache, guest requests, load generator on the same machine. Two ini variants: opcache off vs on (`opcache.enable=1`, `revalidate_freq=60`). Page counts: 60 requests at c=1, 25×c otherwise.

| Page | c | opcache off req/s (p50 / p95 ms) | opcache on req/s (p50 / p95 ms) |
|---|---|---|---|
| `/` home | 1 | 1.91 (513 / 609) | 4.74 (210 / 241) |
| `/` home | 4 | 5.84 (621 / 999) | 15.85 (243 / 272) |
| `/` home | 16 | 8.33 (1,819 / 2,466) | 16.45 (739 / 1,114) |
| `/san-pham?page=2` | 1 | 2.08 (457 / 606) | 5.77 (171 / 195) |
| `/san-pham?page=2` | 4 | 6.61 (565 / 721) | 20.82 (183 / 221) |
| `/san-pham?page=2` | 16 | 8.16 (1,852 / 2,992) | 31.49 (492 / 691) |

**Errors under concurrency:** at c=16 (and a few at c=4) 6–15 requests per run returned non-2xx. `laravel.log` shows `MissingAppKeyException: No application encryption key has been specified` (50 entries). I did not investigate further; my setup injects DB settings with `SetEnv` on thread-safe mod_php, which I suspect races with env loading. Treat these req/s figures as a lower bound from a non-production stack; I did not confirm the cause. Admin/POS/checkout pages were not load-tested.

## 3. Fixes made (minimal, behaviour-checked by tests)
- `PromotionMapper::mapMany` batches target/group lookups (used by admin list and `listActive`).
- Storefront catalog: SQL paging fast path for newest/featured sort without price/attribute filters (equivalence-tested against the legacy path), home limited to 8+8, related products price only the shown cards.
- `ProductService::paginateAdmin`, admin products view now paginated (pager added); per-call category/brand lookup memo in `mapProducts`.
- POS product/customer searches push the limit into the query.
- Migration `2026_12_12_000900` (`idx_orders_ordered_at`) + order-search ordering tweak in `OrderService` (shared file also edited by other agents).
- Lazy image loading on catalog/home.
- Tests: `tests/Feature/Performance/QueryCountTest.php`, `ListBoundsTest.php`, helpers `tests/Support/CountsQueries.php`, `PerfFixtures.php`.

## 4. Not measured / limits
- MariaDB 10.4, not MySQL 8; single machine; load generator competing for CPU.
- Timings on the shared 16 MB-pool XAMPP server are unreliable and not reported as results.
- Price sort/price filter/attribute filter remain O(products); per-line cart/checkout cost and per-card pricing queries are untouched (financial logic).
- Unbounded admin picker pages listed in 2.5 remain slow.
- No admin/POS/checkout HTTP load test; no browser-side asset timings; no Redis, php-fpm, or MySQL 8 tests.

## 5. Recommendations (not measured as applied, except opcache above)
- Enable opcache in production (measured ≈2.5–3.8× req/s above on this stack) and run `config:cache`, `route:cache`, `view:cache`, `event:cache`.
- Use php-fpm/nginx or Apache event+fpm instead of mod_php; this also removes the env-race suspicion.
- MySQL tuning: raise `innodb_buffer_pool_size` (XAMPP default 16 MB is far below the working set), re-run `database/perf/explain.php` on MySQL 8 and confirm the order-search plan.
- Move cache/session/queue to Redis; run several `queue:work` workers.
- Replace the 10k-option selects with AJAX search selects and paginate inventory/batch/alert lists.
- Add a price index/`Pricing::resolveMany` batch path so price sort/filter and cart lines do not price row by row; consider FULLTEXT or prefix search if products grow well beyond 5,000.
- Serve assets via a CDN with long-lived cache headers; consider dropping unused CSS in the admin bundle (1 MB raw).
