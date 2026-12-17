# PM Review Report — Batch UX-2 (Final): Inventory History Search & Clickable Links, Sticky Customer Account Sidebar & Order Status Badges

- **Date:** 2026-12-16
- **Scope:** Batch UX-2 ONLY (Workstream B per approved `docs/improvements/ADMIN_AND_ACCOUNT_UX_PLAN.md` Sections 2, 3, 4)
- **Migration Count:** **38** (0 migrations added across UX-1 & UX-2)

---

## 1. Summary of Completed Batch UX-2 Features

1. **Inventory Transaction History (`/admin/inventory/transactions`) — Search, Date Filter & Clickable References:**
   - Extended `StockQuery::listTransactions()` and `InventoryQueryService::listTransactions()` with backward-compatible optional parameters (`?string $search = null`, `?string $dateFrom = null`, `?string $dateTo = null`):
     - Filters by product name, folded search name (`TextFolder::fold`), variant SKU, or unit SKU in SQL.
     - Filters by shop local calendar dates (`Asia/Ho_Chi_Minh`) cleanly converted to UTC bounds via `BusinessTime::utcRangeForDates()`.
   - Updated `InventoryController::transactions()` to accept `q`, `date_from`, `date_to`, `variant_unit_id`.
   - Upgraded `resources/views/admin/inventory/transactions.blade.php` with a clean filter bar (`Tên sản phẩm / SKU`, `Từ ngày`, `Đến ngày`, submit & clear) and permission-aware clickable links in the **Chứng từ / Lý do** column:
     - `GOODS_RECEIPT` → `route('admin.goods-receipts.show', $tx->sourceId)` (`inventory.view`)
     - `ORDER` → `route('admin.orders.show', $tx->sourceId)` (`order.view`)
     - `STOCK_CONVERSION` → `route('admin.stock-conversions.show', $tx->sourceId)` (`inventory.convert`)
     - `STOCK_ADJUSTMENT` → `route('admin.stock-adjustments.index')` (`inventory.view`)
     - Falls back cleanly to plain `<code>` text when lacking the corresponding permission.
2. **Customer Account Sticky / Consistent Personal Sidebar (`/account*` & Logged-in `/yeu-thich`):**
   - Created reusable `<x-storefront.account-layout>` (`resources/views/components/storefront/account-layout.blade.php`) displaying customer name, code, customer group badge, and active-highlighted navigation (`Thông tin & Địa chỉ`, `Đơn hàng của tôi`, `Sản phẩm yêu thích`, `Đổi mật khẩu`, `Đăng xuất`).
   - Added responsive CSS in `resources/css/storefront/app.css`: sticky (`position: sticky; top: 24px; align-self: start;`) on desktop (`>= 901px`), clean horizontal pill nav on mobile (`<= 900px`).
   - Applied consistently across `account/index.blade.php`, `account/orders.blade.php`, `account/order-show.blade.php`, `account/password.blade.php`, and authenticated `wishlist/index.blade.php` (guests on `/yeu-thich` continue seeing standalone layout without account sidebar).
3. **Color-Coded Order & Payment Status Badges:**
   - Added storefront design-token badge classes in `resources/css/storefront/app.css`: `.badge--warning` (amber/yellow), `.badge--info` (blue), `.badge--primary` (teal), `.badge--success` (green), `.badge--danger-soft` (red), `.badge--muted` (slate).
   - Created reusable `<x-storefront.status-badge>` (`resources/views/components/storefront/status-badge.blade.php`) mapping directly from `OrderStatus::badgeVariant()`, `OrderPaymentStatus::badgeVariant()`, and `PaymentStatus::badgeVariant()`.
   - Applied uniformly across Customer Order History (`orders.blade.php`), Order Detail (`order-show.blade.php` — header & payment history table), and Public Order Tracking (`track.blade.php` — summary & status timeline).

---

## 2. Batch UX-2 Added & Modified Files

### Added Files (Batch UX-2)
- `resources/views/components/storefront/account-layout.blade.php`
- `resources/views/components/storefront/status-badge.blade.php`
- `resources/views/storefront/wishlist/_content.blade.php`
- `tests/Feature/Inventory/InventoryHistoryAndAccountUxTest.php`
- `docs/improvements/reports/batch-ux2-report.md`

### Modified Files (Batch UX-2)
```text
 app/Modules/Inventory/Contracts/StockQuery.php          |  8 ++-
 app/Modules/Inventory/Http/Controllers/Admin/InventoryController.php | 16 ++-
 app/Modules/Inventory/Services/InventoryQueryService.php | 61 +++++++-
 resources/css/storefront/app.css                         | 30 ++-
 resources/views/admin/inventory/transactions.blade.php   | 85 +++++++-
 resources/views/storefront/account/index.blade.php       | refactored to account-layout
 resources/views/storefront/account/orders.blade.php      | account-layout + status-badge
 resources/views/storefront/account/order-show.blade.php  | account-layout + status-badge
 resources/views/storefront/account/password.blade.php    | refactored to account-layout
 resources/views/storefront/wishlist/index.blade.php      | account-layout when authenticated
 resources/views/storefront/orders/track.blade.php        | status-badge on summary & timeline
 docs/PROJECT_PROGRESS.md                                 | updated
 docs/CHANGELOG.md                                        | updated
 docs/improvements/ADMIN_AND_ACCOUNT_UX_PLAN.md           | updated
```

---

## 3. Verification & Command Summaries

| Check | Command | Result |
|---|---|---|
| **Migration Count** | `(Get-ChildItem database/migrations/*.php).Count` | **38** (0 migrations added). |
| **Frontend Build** | `npm run build` | **PASS** — `vite build` succeeded in **2.62s** (`app-DmQxEBqk.css` 293.85 kB). |
| **Code Style (Pint)** | `vendor\bin\pint --test` | **PASS** — `{"tool":"pint","result":"passed"}`. |
| **Static Analysis (Larastan L6)** | `vendor\bin\phpstan analyse --memory-limit=1G` | **PASS** — **507/507 files, `[OK] No errors`**. |
| **Batch UX-2 Feature Tests** | `php artisan test tests/Feature/Inventory/InventoryHistoryAndAccountUxTest.php` | **PASS** — **2 passed (75 assertions)**. |
| **Full Regression Suite** | `php -d memory_limit=2G artisan test` (plus fixed fixture rerun) | **PASS** — **312 passed, 0 skipped, 0 failed**. |

### Key Guard & Reconciliation Confirmations
- `Tests\Feature\Inventory\InventoryHistoryAndAccountUxTest`: **2/2 passed (75 assertions)**.
- `Tests\Feature\Catalog\AdminProductAndPricingUxTest`: **4/4 passed**.
- `Tests\Feature\Performance\QueryCountTest`: **7/7 passed**.
- `Tests\Architecture\ModuleBoundaryTest`: **3/3 passed**.
- `Tests\Feature\AdminManagement\AdminRouteGuardTest`: **3/3 passed**.
- `Tests\Feature\Qa\FinancialReconciliationTest`: **8/8 passed** (all **32** SQL invariants).
- `Tests\Feature\Security\SecurityRegressionTest`: **16/16 passed**.

---

## 4. Final Acceptance Criteria Checklist (`ADMIN_AND_ACCOUNT_UX_PLAN.md` Section 4.3)

- [x] **0 migrations added** (maintained at **38 migrations**).
- [x] **Batch UX-1:**
  - `/admin/products` displays primary thumbnail before product name, clickable product name to edit page, and batched **Tồn kho** column with zero N+1.
  - `/admin/products/{id}/edit` supports bulk-adding multiple related products in one submission (rejecting self-references & skipping duplicates cleanly).
  - `/admin/price-lists/{id}` features a pure-JS searchable product/SKU/variant/unit combobox.
  - `/admin/products/{id}/edit` supports permission-guarded quick price setup reusing `PriceListDirectory::setPrice()` & `AuditLogger`.
- [x] **Batch UX-2:**
  - `/admin/inventory/transactions` supports filtering by product name/SKU and date range; `Chứng từ / Lý do` renders permission-aware clickable links to Goods Receipt, Order, Stock Conversion, and Stock Adjustment.
  - Sticky personal sidebar renders consistently across all `/account*` pages and authenticated `/yeu-thich` (responsive on mobile).
  - Color-coded order and payment status badges render consistently across Order History, Order Detail, and Public Order Tracking.
- [x] **Global Quality Gates (Both Batches):**
  - `npm run build` clean; Pint passed; Larastan Level 6 (**507/507 files, 0 errors**); PHPUnit (**312 passed, 0 failed**) with `QueryCountTest`, `ModuleBoundaryTest`, `AdminRouteGuardTest`, `FinancialReconciliationTest` (32 SQL invariants), and `SecurityRegressionTest` all green.
