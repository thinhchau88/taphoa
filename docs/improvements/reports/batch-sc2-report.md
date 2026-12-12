# Batch SC-2 PM Review Report — Core Stock Conversion Engine, Reversal, Admin UI & Concurrency

- **Date:** 2026-12-12
- **Scope:** Batch SC-2 ONLY — Core Stock Conversion & Reversal Engine (`Inventory`), Admin UI (`/admin/stock-conversions`), Reconciler (+2 SQL invariants), and Multi-Process Concurrency Race
- **Database Migrations:** **35** (+1 additive migration `2026_12_13_000940_create_stock_conversions_tables`; up/down/up verified)
- **Batch SC-3 Work:** None started (strictly isolated to Batch SC-2)

---

## 1. Summary of Completed Features

### Database (1 Additive Migration: 34 → 35)
- Added `database/migrations/2026_12_13_000940_create_stock_conversions_tables.php`:
  - Creates append-only `stock_conversions` (`uq_stock_conversions_code`, `uq_stock_conversions_reverses_conversion_id`, `uq_stock_conversions_idempotency_key`, `idx_stock_conversions_converted_at`, `RESTRICT` FKs to `warehouses`, `orders`, `stock_conversions`, `admins`).
  - Creates append-only `stock_conversion_items` (`uq_stock_conversion_items_stock_conversion_id_line_no`, composite FKs `(source_variant_unit_id, product_variant_id)` and `(target_variant_unit_id, product_variant_id)` → `product_variant_units(id, product_variant_id)` `ON DELETE RESTRICT`, plus all 5 DB `CHECK` constraints `chk_stock_conversion_items_1..5`).
  - Verified `php artisan migrate`, `php artisan migrate:rollback --step=1`, and `php artisan migrate` cleanly on MariaDB 10.4.32.

### Core Stock Conversion & Reversal Engine (`Inventory` Module)
- Added `CONVERT_OUT` & `CONVERT_IN` to `InventoryTransactionType`.
- Added `StockConversion`, `StockConversionItem`, `StockConverted` event, DTOs (`StockConversionData`, `StockConversionItemData`, `ConvertibleBatchOptionData`), `StockConversionPort` contract (bound in `InventoryServiceProvider`), and `StockConversionService`.
- Enforced all business, accounting, and concurrency guarantees:
  - **Zero silent conversion:** strictly explicit, audited (`AuditLogger`), reason-mandatory operations; normal sales remain unit-isolated.
  - **Exact whole-number basis conservation:** both split (`1 Thùng 24 → 24 Lon`) and merge (`6 Lon → 1 Lốc 6`) within the same `product_variant_id` and same `ACTIVE` non-expired `inventory_batch_id`; non-divisible quantities (e.g., `23 Lon → Thùng 24`) rejected.
  - **Exact cost preservation (§4):** `Money::ratio` with full-depletion sweep (`on_hand_quantity == 0 => total_cost == 0.00`). Verified by splitting `1 Thùng` at `500,000đ` into `24 Lon` and selling all `24 Lon` across 4 sales (`1 + 5 + 10 + 8`) → total COGS equals **exact `500,000.00` VND** (0 đồng drift).
  - **Reserved & Status Guards:** converts only `on_hand_quantity - reserved_quantity`; blocks `BLOCKED` and expired batches; blocks inactive target units while allowing draining of inactive source units.
  - **Idempotency & Safe Reversal:** `idempotency_key` deduplication (plus duplicate-key 1062 winner recovery); one-time reversal (`reverses_conversion_id`) blocked if already reversed, if reversing a reversal, or if `target_balance_id` has any subsequent ledger transaction after the original `CONVERT_IN`; restores **exact original quantities and exact original `cost_amount`**.
  - **Deadlock & MVCC Safety:** pre-seeds missing `inventory_stocks` rows via `insertOrIgnore`, avoids `lockForUpdate()` gap locks on empty `uq_stock_conversions_idempotency_key`, locks `inventory_stocks` ascending by `product_variant_unit_id` (matching `StockAllocationService`), avoids locking `inventory_batches` ahead of balances, and locks balances in deterministic `(batch_id, unit_id)` order via locking reads (eliminating stale `REPEATABLE READ` snapshots).

### Bonus Defect Caught & Fixed During SC-2 QA
- **`OrderService::recordAllocations` 4-decimal `unit_cost` truncation:** Our `500,000đ / 24` test exposed that `$takeCost->ratio(1, $take)` rounded `unit_cost` to an integer before `bcdiv(..., '1', 4)`, tripping Reconciler's 4-decimal check when selling fractional-cost split units. Updated to `bcdiv((string) $takeCost->amount(), (string) $take, 4)` (and same for `order_items.unit_cost`), keeping `total_cost` untouched and making all 32 Reconciler invariants pass cleanly.

### Admin UI (`/admin/stock-conversions`, Locked Permission: `inventory.convert`)
- Added 6 routes in `app/Modules/Inventory/Routes/admin.php` all guarded by `auth:admin`, `active.account`, and `permission:inventory.convert` (matching locked PM decision; activates `"Chuyển đổi đơn vị"` in `config/navigation.php`):
  - `GET /admin/stock-conversions` (`index`)
  - `GET /admin/stock-conversions/create` (`create`)
  - `GET /admin/stock-conversions/options` (`options` — AJAX FEFO batch list)
  - `POST /admin/stock-conversions` (`store`)
  - `GET /admin/stock-conversions/{conversionId}` (`show`)
  - `POST /admin/stock-conversions/{conversionId}/reverse` (`reverse`)
- Added Tabler 1.x views (`resources/views/admin/inventory/conversions/{index,create,show}.blade.php`) with FEFO batch recommendation (`[Đề xuất FEFO]`) and live quantity/basis/estimated-cost preview.

### Reconciler & Concurrency
- Extended `tests/Feature/Qa/Support/Reconciler.php` with **+2 SQL invariants** (**32 total invariants**):
  1. `conversion ledger sums to zero in basis and cost (per conversion)`
  2. `conversion item cost and basis match ledger`
- Added `tests/Feature/Inventory/StockConversionTest.php` (3 comprehensive tests, 57 assertions).
- Added simultaneous multi-process race `test_stock_conversion_racing_with_pos_sales_never_oversells_or_deadlocks` to `tests/Feature/Qa/ConcurrencyTest.php` (4 convert workers + 4 POS sale workers racing over 4 cartons at the exact same instant).

---

## 2. File Inventory & Migration Confirmation

- **Migration count:** **35** (`(Get-ChildItem database\migrations\*.php).Count = 35`).

### Added Files (`16` code/test/view/migration files + report)
- `database/migrations/2026_12_13_000940_create_stock_conversions_tables.php`
- `app/Modules/Inventory/Contracts/StockConversionPort.php`
- `app/Modules/Inventory/DTOs/ConvertibleBatchOptionData.php`
- `app/Modules/Inventory/DTOs/StockConversionData.php`
- `app/Modules/Inventory/DTOs/StockConversionItemData.php`
- `app/Modules/Inventory/Events/StockConverted.php`
- `app/Modules/Inventory/Models/StockConversion.php`
- `app/Modules/Inventory/Models/StockConversionItem.php`
- `app/Modules/Inventory/Services/StockConversionService.php`
- `app/Modules/Inventory/Http/Controllers/Admin/StockConversionController.php`
- `app/Modules/Inventory/Http/Requests/StoreStockConversionRequest.php`
- `app/Modules/Inventory/Http/Requests/ReverseStockConversionRequest.php`
- `resources/views/admin/inventory/conversions/index.blade.php`
- `resources/views/admin/inventory/conversions/create.blade.php`
- `resources/views/admin/inventory/conversions/show.blade.php`
- `tests/Feature/Inventory/StockConversionTest.php`
- `docs/improvements/reports/batch-sc2-report.md`

### Modified Files (`7` code/test files: `+157 / -6` lines + `3` doc files)
- `app/Modules/Inventory/Enums/InventoryTransactionType.php`
- `app/Modules/Inventory/Providers/InventoryServiceProvider.php`
- `app/Modules/Inventory/Routes/admin.php`
- `app/Modules/Order/Services/OrderService.php`
- `tests/Feature/Qa/Support/Reconciler.php`
- `tests/Feature/Qa/Support/concurrency_worker.php`
- `tests/Feature/Qa/ConcurrencyTest.php`
- `docs/PROJECT_PROGRESS.md`
- `docs/CHANGELOG.md`
- `docs/improvements/STOCK_CONVERSION_PLAN.md`

---

## 3. Automated Verification Results (Observed After Final Code Edit)

| Check | Command | Exact Observed Result |
|---|---|---|
| Frontend Build | `npm run build` | **Passed** (`✓ built in 9.67s`) |
| Migration up/down/up | `php artisan migrate` / `migrate:rollback --step=1` / `migrate` | **Passed** (`35` migrations total) |
| Code Style | `composer format` / `pint --test` | **Passed** (`{"tool":"pint","result":"passed"}`) |
| Static Analysis | `phpstan analyse --memory-limit=1G` (Larastan Level 6) | **Passed** (`499/499 [============================] 100% [OK] No errors`) |
| **Full Suite (incl. Concurrency)** | `$env:COMPOSER_PROCESS_TIMEOUT='900'; composer check` | **Passed** — **291 passed, 0 skipped, 0 failed (3,320 assertions)** in `383.09s` |
| **Full Concurrency Suite** | `Tests\Feature\Qa\ConcurrencyTest` (`taphoa_test_conc`) | **Passed (8/8)** — 0 deadlocks, 0 errors, 0 negative stock, 0 reconciler violations |
| Stock Conversion Suite | `Tests\Feature\Inventory\StockConversionTest` | **Passed (3/3)** — 57 assertions |
| Financial Reconciliation | `Tests\Feature\Qa\FinancialReconciliationTest` | **Passed (8/8)** — all **32** SQL invariants clean |
| Route Auth Guard | `Tests\Feature\AdminManagement\AdminRouteGuardTest` | **Passed (3/3)** — all 6 `/admin/stock-conversions*` routes verified guarded |
| Architecture Guard | `Tests\Architecture\ModuleBoundaryTest` | **Passed (3/3)** — zero cross-module violations |
| Performance / N+1 Guard | `Tests\Feature\Performance\QueryCountTest` | **Passed (7/7)** |

---

## 4. Risks / Notes & Readiness for Batch SC-3 (Awaiting Approval)

- **Zero blockers / zero regressions.**
- **Note on MariaDB vs MySQL 8:** All locking & concurrency tests ran on local MariaDB 10.4.32; re-running `ConcurrencyTest` on MySQL 8 before production remains part of the pre-go-live checklist.
- **Next Approved Batch Scope (Batch SC-3 — 0 migrations):**
  - Enhance `StockAllocationService` insufficient-stock error to report available stock in alternative units of the same variant (zero automatic conversion).
  - Add POS quick-conversion endpoints (`GET /pos/stock-conversions/options`, `POST /pos/stock-conversions` guarded by `permission:inventory.convert`) and POS modal shortcut when a cashier hits an out-of-stock unit while another unit of the same variant has stock.
  - Update operational documentation (`docs/stock-workflows.md`, `docs/admin-guide.md`, `docs/pos-guide.md`, `docs/PROJECT_PROGRESS.md`, `docs/CHANGELOG.md`) and export final Stock Conversion report.

**STOPPED after Batch SC-2. Awaiting explicit PM/BA approval to start Batch SC-3.**
