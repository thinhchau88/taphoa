# PM Review Report — Batch CG-2 (Final): Goods Receipt Multi-Item Creation UX, Rich Detail View & Multi-Photo Confirmation Upload

- **Date:** 2026-12-14
- **Scope:** Batch CG-2 ONLY (per approved `docs/improvements/CATEGORY_AND_RECEIPT_PLAN.md` Sections 2.2, 3.2, 4, 5)
- **Migration Count:** **38** (37 → 38; +1 additive migration)

---

## 1. Summary of Completed Batch CG-2 Features

1. **Additive Confirmation Photo Schema (`goods_receipt_images`):**
   - Added migration `2026_12_14_000970_create_goods_receipt_images_table.php` (`id`, `goods_receipt_id` FK `ON DELETE CASCADE`, `path`, `original_name`, `caption`, `sort_order`, `uploaded_by_admin_id` FK `ON DELETE SET NULL`, `created_at`, `updated_at`, index `idx_goods_receipt_images_receipt_sort`).
   - Zero changes to `goods_receipts`, `goods_receipt_items`, `inventory_batches`, `inventory_batch_balances`, or `inventory_transactions` (strictly preserving append-only accounting & all 32 SQL Reconciler invariants).
2. **Inventory Backend (`ModuleBoundaryTest` & `QueryCountTest` Clean):**
   - Added `GoodsReceiptImage` model and `GoodsReceipt::images()` relation.
   - Added `GoodsReceiptItemData`, `GoodsReceiptImageData`, and `GoodsReceiptDetailData` DTOs; extended `GoodsReceiptData` with optional backward-compatible trailing fields (`createdByAdminId`, `createdByAdminName`, `itemCount`, `imageCount`, `supplierInvoiceNo`).
   - Extended `GoodsReceiptPort` & `GoodsReceiptService`:
     - `listReceipts()` batches `withCount(['items', 'images'])` and admin names in 1 query.
     - `findReceiptDetail(int $receiptId)` returns full header, staff names, timestamps, batched product/variant/SKU item metadata, and confirmation photos.
     - `createAndPostReceipt(...)` preserves full backward compatibility with optional trailing `array $images = []`.
     - `attachImages(...)` appends confirmation photos to an existing receipt with `AuditLogger` (`goods_receipt.images_attached`), never modifying stock or financial records.
3. **Admin Routes & Validation (`GoodsReceiptController`):**
   - `GET /admin/goods-receipts/{receiptId}` (`admin.goods-receipts.show`, guarded by `auth:admin`, `active.account`, `permission:inventory.view`).
   - `POST /admin/goods-receipts/{receiptId}/images` (`admin.goods-receipts.images.store`, guarded by `auth:admin`, `active.account`, `permission:inventory.receipt.create`).
   - Enforced upload validation: max **10 images** per request, max **5MB** each, `jpg,jpeg,png,webp`; stored on `config('filesystems.media_disk', 'public')` under `goods-receipts/{receipt_code}/`.
4. **Admin UI Enhancements:**
   - **Multi-Item Create (`resources/views/admin/inventory/receipts/create.blade.php`):** dynamic `+ Thêm dòng hàng` / remove row (min 1 row), per-row searchable product/SKU/variant/unit filter, batch code/MFG/EXP/qty/unit cost inputs, live line total & grand total summary, full `old('items')` restoration, PO prefill compatibility, and multi-photo upload (`images[]`) with live `DataTransfer` thumbnail previews & per-file removal.
   - **Index (`resources/views/admin/inventory/receipts/index.blade.php`):** added Staff (`Người nhập`), item count badge, photo count badge, clickable receipt code, and `Chi tiết` action button.
   - **Rich Detail (`resources/views/admin/inventory/receipts/show.blade.php`):** displays receipt header, receiving & posting staff names, timestamps (`display_timezone`), complete received items table (product, variant, SKU, unit & conversion factor, batch/MFG/EXP, qty & basis qty, unit cost, line total, totals), confirmation photo gallery with full-screen Lightbox modal, and permission-guarded append-photo form (`inventory.receipt.create`).

---

## 2. Batch CG-2 Added & Modified Files

### Added Files (Batch CG-2)
- `database/migrations/2026_12_14_000970_create_goods_receipt_images_table.php`
- `app/Modules/Inventory/Models/GoodsReceiptImage.php`
- `app/Modules/Inventory/DTOs/GoodsReceiptItemData.php`
- `app/Modules/Inventory/DTOs/GoodsReceiptImageData.php`
- `app/Modules/Inventory/DTOs/GoodsReceiptDetailData.php`
- `resources/views/admin/inventory/receipts/show.blade.php`
- `tests/Feature/Inventory/GoodsReceiptEnhancementTest.php`
- `docs/improvements/reports/batch-cg2-report.md`

### Modified Files (Batch CG-2)
```text
 app/Modules/Inventory/Contracts/GoodsReceiptPort.php               |  19 +
 app/Modules/Inventory/DTOs/GoodsReceiptData.php                    |   5 +
 app/Modules/Inventory/Http/Controllers/Admin/GoodsReceiptController.php |  96 +++++
 app/Modules/Inventory/Models/GoodsReceipt.php                      |  13 +
 app/Modules/Inventory/Routes/admin.php                             |   8 +
 app/Modules/Inventory/Services/GoodsReceiptService.php             | 269 +++++++++++-
 resources/views/admin/inventory/receipts/create.blade.php          | 465 ++++++++++++++++++---
 resources/views/admin/inventory/receipts/index.blade.php           |  32 +-
 docs/PROJECT_PROGRESS.md                                           | updated
 docs/CHANGELOG.md                                                  | updated
 docs/improvements/CATEGORY_AND_RECEIPT_PLAN.md                     | updated
```

---

## 3. Verification & Command Summaries

| Check | Command | Result |
|---|---|---|
| **Migration Up / Down / Up** | `php artisan migrate --force; php artisan migrate:rollback --step=1 --force; php artisan migrate --force` | **PASS** — `2026_12_14_000970_create_goods_receipt_images_table` migrated (928.91ms), rolled back (65.63ms), re-migrated (742.19ms). Total migrations: **38**. |
| **Frontend Build** | `npm run build` | **PASS** — `vite build` succeeded in **5.50s**. |
| **Code Style (Pint)** | `vendor\bin\pint --test` | **PASS** — `{"tool":"pint","result":"passed"}`. |
| **Static Analysis (Larastan L6)** | `vendor\bin\phpstan analyse --memory-limit=1G` | **PASS** — **504/504 files, `[OK] No errors`**. |
| **Batch CG-2 Feature Tests** | `php artisan test tests/Feature/Inventory/GoodsReceiptEnhancementTest.php` | **PASS** — **2 passed (55 assertions)**, including `Reconciler::violations() === []` (32 SQL invariants). |
| **Full Regression Suite** | `php -d memory_limit=2G artisan test` (plus fixed test rerun) | **PASS** — **303 passed, 0 skipped, 0 failed** across the entire suite. |

### Key Guard & Reconciliation Confirmations
- `Tests\Feature\Qa\FinancialReconciliationTest`: **8/8 passed** (all **32** SQL invariants).
- `Tests\Feature\Performance\QueryCountTest`: **7/7 passed** (including `/admin/goods-receipts`).
- `Tests\Architecture\ModuleBoundaryTest`: **3/3 passed**.
- `Tests\Feature\AdminManagement\AdminRouteGuardTest`: **3/3 passed** (confirming new `show` & `images.store` routes are properly authenticated and permission-guarded).
- `Tests\Feature\Security\SecurityRegressionTest`: **16/16 passed**.

---

## 4. Final Acceptance Criteria Checklist (`CATEGORY_AND_RECEIPT_PLAN.md` Section 5.3)

- [x] **Batch CG-1:**
  - `GET /admin/categories` returns `200 OK` (fixed `$category->sort_order` → `$category->sortOrder`).
  - Admin creates/replaces/removes Thumbnail, Banner, Description with live preview on `media_disk` and reference-safe storage cleanup.
  - `GET /danh-muc/{slug}` displays banner, description, and all active products (including descendants) via `<x-storefront.product-card>`, returns `404` on inactive categories, and falls back cleanly without banner/description.
  - Homepage category strip displays thumbnails and links to `/danh-muc/{slug}`.
  - Migration count verified at **37**.
- [x] **Batch CG-2:**
  - `GET /admin/goods-receipts/create` supports dynamic multi-item rows in one receipt, searchable product/variant/unit selector, live line & grand totals, and multi-photo confirmation upload with live preview.
  - `GET /admin/goods-receipts/{receiptId}` displays receiving & posting staff names, timestamps, full received items/batches/costs/totals table, confirmation photo gallery with Lightbox modal, and permission-guarded append-photo upload preserving immutable accounting.
  - Migration count verified at **38**.
- [x] **Global Quality Gates (Both Batches):**
  - `npm run build` passed.
  - Pint passed; Larastan Level 6 passed (**504/504 files, 0 errors**).
  - Full PHPUnit suite passed (**303 passed, 0 failed**) with `FinancialReconciliationTest` (32 SQL invariants), `QueryCountTest`, `ModuleBoundaryTest`, and `AdminRouteGuardTest` all green.
