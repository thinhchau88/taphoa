# Batch SC-1 PM Review Report — Multi-Unit Packaging Management on Products

- **Date:** 2026-12-12
- **Scope:** Batch SC-1 ONLY — Multi-Unit Packaging Management (`Product` module + Admin Product Edit UI)
- **Database Migrations:** **34** (0 schema changes in Batch SC-1)
- **Batch SC-2 / SC-3 Work:** None started (strictly isolated to Batch SC-1)

---

## 1. Summary of Completed Features

### Backend (`Product` Module)
- Extended `ProductCatalog` contract, `VariantUnitData` DTO (`sortOrder`), and `ProductService`:
  - **`addVariantUnit(...)`:** adds additional packaging units (e.g., `Lốc 6` x6, `Thùng 24` x24) to any product variant, enforcing product ownership check, unit existence, duplicate-unit prevention, SKU/barcode uniqueness, `conversion_factor >= 1`, `AuditLogger` (`variant_unit.created`), and `VariantChanged` dispatch.
  - **`updateVariantUnit(...)`:** updates SKU, sales/purchase channel flags (`is_sellable_online`, `is_sellable_pos`, `is_purchasable`), `sort_order`, `is_active`, and (only when unlocked) `conversion_factor`:
    - Always rejects changing `conversion_factor` on the basis unit (`variant_unit.basis_factor_fixed`).
    - Automatically locks `conversion_factor` once a unit has any row in `inventory_transactions`, `inventory_batch_balances`, `goods_receipt_items`, `stock_adjustment_items`, `purchase_order_items`, `order_items`, or `stock_conversion_items` (`variant_unit.factor_locked`).
    - Allows deactivating (`is_active = false`) a unit with history (preserving historical data) while blocking deactivation of the last remaining active unit of a variant (`variant_unit.last_active_unit`).
    - Logs `AuditLogger` (`variant_unit.updated`).
  - **`listUnitsByVariant(int $variantId)`:** ordered unit listing for both Product Admin and upcoming Batch SC-2 Stock Conversion.
  - **`variantUnitHasHistory(int $variantUnitId)` & `listLockedUnitIdsForProduct(int $productId)`:** batched history lookup keeping `ModuleBoundaryTest` green and avoiding N+1 queries on product edit.
  - **`addVariantUnitBarcode(...)`:** product-scoped barcode creation with `AuditLogger` (`variant_unit.barcode_added`).

### Admin Routes, Validation & UI
- Added `StoreVariantUnitRequest` and `UpdateVariantUnitRequest`.
- Added 3 guarded Admin routes (`auth:admin`, `active.account`, `permission:products.update`) in `app/Modules/Product/Routes/admin.php`:
  - `POST /admin/products/{productId}/variants/{variantId}/units` (`admin.products.variants.units.store`)
  - `PATCH /admin/products/{productId}/units/{variantUnitId}` (`admin.products.units.update`)
  - `POST /admin/products/{productId}/units/{variantUnitId}/barcodes` (`admin.products.units.barcodes.store`)
- Added the **"Đơn vị tính & Đóng gói bán hàng"** card in `resources/views/admin/product/form.blade.php`:
  - Lists every variant's packaging units with basis/locked badges, editable/locked conversion factor, SKU, barcodes + inline barcode adder, channel/active toggles, and an inline form to add unused packaging units (e.g., `Thùng 24`, `Lốc 6`, `Hộp`, `Chai`, `Lon`).

---

## 2. File Inventory & Migration Confirmation

- **Migration count:** **34** (`(Get-ChildItem database\migrations\*.php).Count = 34`, 0 new migrations in SC-1).

### Added Files
- `app/Modules/Product/Http/Requests/StoreVariantUnitRequest.php`
- `app/Modules/Product/Http/Requests/UpdateVariantUnitRequest.php`
- `tests/Feature/Product/BatchSC1VariantUnitManagementTest.php`
- `docs/improvements/STOCK_CONVERSION_PLAN.md`
- `docs/improvements/reports/batch-sc1-report.md`

### Modified Files (`6` code files: `+559 / -4` lines + `2` doc files)
- `app/Modules/Product/Contracts/ProductCatalog.php`
- `app/Modules/Product/DTOs/VariantUnitData.php`
- `app/Modules/Product/Services/ProductService.php`
- `app/Modules/Product/Http/Controllers/Admin/ProductController.php`
- `app/Modules/Product/Routes/admin.php`
- `resources/views/admin/product/form.blade.php`
- `docs/PROJECT_PROGRESS.md`
- `docs/CHANGELOG.md`

---

## 3. Automated Verification Results (Observed After Final Code Edit)

| Check | Command | Exact Observed Result |
|---|---|---|
| Batch SC-1 Feature Tests | `php artisan test tests/Feature/Product/BatchSC1VariantUnitManagementTest.php` | **Passed** — **2 passed (51 assertions)** in `64.35s` |
| Code Style | `composer format` / `pint --test` | **Passed** (`{"tool":"pint","result":"passed"}`) |
| Static Analysis | `phpstan analyse --memory-limit=1G` (Larastan Level 6) | **Passed** (`488/488 [============================] 100% [OK] No errors`) |
| Full Regression Suite | `$env:QA_SKIP_CONCURRENCY='1'; composer check` | **Passed** — **280 passed, 7 skipped (`ConcurrencyTest`), 0 failed (3,017 assertions)** in `202.71s` |
| Route Auth Guard | `Tests\Feature\AdminManagement\AdminRouteGuardTest` | **Passed (3/3)** — all 3 new variant-unit routes verified guarded |
| Architecture Guard | `Tests\Architecture\ModuleBoundaryTest` | **Passed (3/3)** — zero cross-module violations |
| Financial Reconciliation | `Tests\Feature\Qa\FinancialReconciliationTest` | **Passed (8/8)** — all 30 SQL invariants intact |
| Performance / N+1 Guard | `Tests\Feature\Performance\QueryCountTest` | **Passed (7/7)** |

### New Batch SC-1 Tests (`BatchSC1VariantUnitManagementTest` — 2 tests, 51 assertions)
1. `test_admin_can_add_update_and_add_barcodes_for_multi_packaging_units_and_storefront_shows_them`:
   - Verifies Admin edit UI renders Packaging Units panel, adds `Thùng 24` (`x24`, SKU, barcode) and `Lốc 6` (`x6`), rejects duplicate unit, allows updating `Lốc` factor (`6 → 4`) before stock history, adds extra barcode searchable by `findByBarcode()`, records `audit_logs`, and confirms storefront product detail displays both `Chai` and `Thùng 24` with their independent prices.
2. `test_conversion_factor_locks_after_inventory_history_basis_is_immutable_and_last_active_unit_cannot_be_disabled`:
   - Verifies basis unit factor cannot be changed (`variant_unit.basis_factor_fixed`), rejects cross-product tampering (`variant_unit.not_found`), confirms `Thùng 24` locks automatically after receiving stock (`variant_unit.factor_locked` + `"Đã khóa hệ số"` badge), confirms deactivating `Thùng 24` preserves history, and blocks deactivating the last remaining active unit (`variant_unit.last_active_unit`).

---

## 4. Readiness for Batch SC-2 (Awaiting Approval)

- **Zero blockers / zero regressions.**
- **Locked PM/BA decisions for Batch SC-2:**
  - Permission `inventory.convert` shared for listing (`/admin/stock-conversions`), viewing detail, creating conversions, and reversing conversions (no separate `inventory.convert.reverse` permission).
  - 1 additive migration (`34 → 35`): `create_stock_conversions_tables.php` (`stock_conversions` & `stock_conversion_items` with composite FKs and all 5 DB check constraints).
  - Full `ConcurrencyTest` (including a new simultaneous convert-vs-sell race test) and `Reconciler` (+2 conversion invariants = 32 SQL invariants) will be run in Batch SC-2.

**STOPPED after Batch SC-1. Awaiting explicit PM/BA approval to start Batch SC-2.**
