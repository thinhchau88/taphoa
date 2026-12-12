# Batch 4 PM Review Report — Product-Level Discounts & Single-Coupon Combination

- **Date:** 2026-12-12
- **Scope:** Batch 4 ONLY — **Phase D** (Product-Level Discounts & Single-Coupon Combination)
- **Database Migrations:** **33** (+1 additive migration `2026_12_12_000920_create_product_discounts_table` + `uq_product_variants_id_product_id`; zero changes to `orders` / `order_items`)
- **Batch 5 Work:** None started (strictly isolated to Batch 4)

---

## 1. Summary of Completed Features

### Database & Cross-Table Integrity (1 Additive Migration: 32 → 33)
- Added `database/migrations/2026_12_12_000920_create_product_discounts_table.php`:
  - Adds unique index `uq_product_variants_id_product_id` on `product_variants(id, product_id)`.
  - Creates `product_discounts` with composite FKs `(product_variant_id, product_id) → product_variants(id, product_id)` and `(product_variant_unit_id, product_variant_id) → product_variant_units(id, product_variant_id)` (`ON DELETE RESTRICT`), guaranteeing at the DB level that a unit-specific discount can never reference a unit belonging to another product.
  - Enforces DB check constraints: `discount_type IN ('PERCENT', 'FIXED')`, `discount_value > 0`, `PERCENT <= 100`, `ends_at > starts_at`, and paired nullability of `(product_variant_id, product_variant_unit_id)`.
  - Adds lookup indexes `idx_product_discounts_lookup` and `idx_product_discounts_unit_lookup`.
- Verified `migrate`, `migrate:rollback --step=1`, and `migrate` cleanly on MariaDB 10.4.32.
- Zero changes to `orders` or `order_items` schema or column semantics.

### Product Discount Engine & Admin CRUD (`Promotion` Module)
- Added `ProductDiscount`, `ProductDiscountData`, `ResolvedProductDiscount`, `ProductDiscountResolver`, `ProductDiscountAdmin`, and `ProductDiscountService`.
- Supports `PERCENT` and `FIXED` discounts at product-wide (`product_variant_unit_id = NULL`) or unit-specific scope, always calculated against the customer's resolved selling price from `PriceResolver`.
- **Precedence & Runtime Safety:**
  - Unit-specific discount overrides product-wide discount; never stacks multiple product discounts.
  - Batched `resolveMany()` uses **1 single SQL query** excluding inactive/soft-deleted products, variants, and units, future/expired windows, and inactive records.
  - Deterministic overlap tie-breaker (`updated_at DESC, id DESC`) with `Log::warning('product_discount.overlap_detected', ...)`.
  - Dynamic runtime capping: if a `FIXED` discount exceeds the resolved selling price (e.g., wholesale or tier price), caps at `resolvedUnitPrice` (final price `0 ₫`, never negative) and logs `Log::warning('product_discount.fixed_exceeds_price', ...)`.
- **Admin CRUD (`/admin/product-discounts`, guarded by `permission:promotion.manage`):**
  - Full create/edit/toggle/delete UI (`resources/views/admin/product-discount/{index,form}.blade.php`) with dynamic product → selling-unit selector and sidebar entry under **Bán hàng**.
  - Enforces overlap rejection on active time windows for the same `(product_id, product_variant_unit_id)` scope, unit/product mismatch rejection, `PERCENT <= 100`, `FIXED <= current retail price` in Admin validation, and `AuditLogger` entries (`created`, `updated`, `activated`, `deactivated`, `deleted`).

### Financial Calculation & Single-Coupon Combination (`Cart`, `Sales`, `Checkout`)
- Strictly preserves existing financial model & 30 SQL reconciliation invariants:
  - `gross_amount = unit_price * quantity`
  - `line_total = gross_amount - discount_amount` (product discount deducted ONCE)
  - Evaluates at most **ONE** valid coupon on the post-product-discount eligible subtotal (`SUM(line_total)` via `PromotionLineInput::$lineTotal`), explicitly rejecting multiple/comma-separated/array coupons (`promotion.multiple_coupons_not_allowed`).
  - Allocates coupon proportionally via `Money::allocate()` into `order_discount_allocated` → `net_amount = line_total - order_discount_allocated`.
  - `grand_total = items_subtotal - items_discount_total - order_discount_amount + shipping_fee = SUM(net_amount) + shipping_fee` (`>= 0`).
- Preserves immutable `orders` / `order_items` snapshots so editing or deleting live discounts never alters past orders or refund/cancellation accounting.

### Storefront UI Display
- Consistently displays original strikethrough price, discounted price, and discount badge (`-5%` / `-5.000 ₫`) across Homepage, Product Listing, Search, Related Products, Product Detail, Mini Cart, Cart, and Checkout.
- Visual-only JS countdown (`[data-countdown-end]`) renders **strictly when `ends_at` is configured**, ticks every second, and stops/hides automatically upon expiration (never displays fake countdowns).
- Cart & Checkout display separated Gross Subtotal (`Tổng tiền hàng`), Product Discounts (`Giảm giá sản phẩm`), Subtotal (`Tạm tính`), Single Coupon input, Shipping Fee, and Estimated Grand Total.

---

## 2. File Inventory & Migration Confirmation

- **Migration count:** **33** (`(Get-ChildItem database\migrations\*.php).Count = 33`).

### Batch 4 Added Files
- `database/migrations/2026_12_12_000920_create_product_discounts_table.php`
- `app/Modules/Promotion/Models/ProductDiscount.php`
- `app/Modules/Promotion/DTOs/ProductDiscountData.php`
- `app/Modules/Promotion/DTOs/ResolvedProductDiscount.php`
- `app/Modules/Promotion/Contracts/ProductDiscountResolver.php`
- `app/Modules/Promotion/Contracts/ProductDiscountAdmin.php`
- `app/Modules/Promotion/Services/ProductDiscountService.php`
- `app/Modules/Promotion/Http/Controllers/Admin/ProductDiscountController.php`
- `app/Modules/Promotion/Http/Requests/SaveProductDiscountRequest.php`
- `resources/views/admin/product-discount/index.blade.php`
- `resources/views/admin/product-discount/form.blade.php`
- `tests/Feature/Storefront/Batch4ProductDiscountsAndCouponTest.php`
- `docs/improvements/reports/batch-4-report.md`
- `docs/improvements/reports/batch-4-screenshots/home-desktop-1920.png`
- `docs/improvements/reports/batch-4-screenshots/product-detail-desktop-1920.png`
- `docs/improvements/reports/batch-4-screenshots/product-detail-mobile-390.png`

### Batch 4 Modified Files
- `app/Modules/Promotion/DTOs/PromotionLineInput.php`
- `app/Modules/Promotion/Services/PromotionService.php`
- `app/Modules/Promotion/Routes/admin.php`
- `app/Modules/Promotion/Providers/PromotionServiceProvider.php`
- `app/Modules/Cart/DTOs/CartData.php`
- `app/Modules/Cart/DTOs/CartItemData.php`
- `app/Modules/Cart/Services/CartService.php`
- `app/Modules/Sales/DTOs/StorefrontProductCardData.php`
- `app/Modules/Sales/DTOs/StorefrontProductDetailData.php`
- `app/Modules/Sales/Services/StorefrontCatalogService.php`
- `app/Modules/Sales/Providers/SalesServiceProvider.php`
- `app/Modules/Sales/Services/SaleQuoteService.php`
- `app/Modules/Sales/Http/Controllers/Storefront/CatalogController.php`
- `app/Modules/Sales/Http/Controllers/Storefront/CartController.php`
- `app/Modules/Sales/Http/Controllers/Storefront/CheckoutController.php`
- `config/navigation.php`
- `resources/views/storefront/home.blade.php`
- `resources/views/storefront/catalog/index.blade.php`
- `resources/views/storefront/catalog/show.blade.php`
- `resources/views/storefront/partials/mini-cart-body.blade.php`
- `resources/views/storefront/cart/index.blade.php`
- `resources/views/storefront/checkout/index.blade.php`
- `resources/js/storefront/app.js`
- `resources/css/storefront/app.css`
- `docs/PROJECT_PROGRESS.md`
- `docs/CHANGELOG.md`

---

## 3. Automated Verification Results (Observed After Final Code Edit)

| Check | Command | Result |
|---|---|---|
| Frontend build | `npm run build` | **Passed** (`✓ built in 2.41s`; `app-DFVVmb0w.css` 289.39 kB, `app-BBb14_TA.js` 7.78 kB) |
| Migration up/down/up | `php artisan migrate` / `migrate:rollback --step=1` / `migrate` | **Passed** (`33` migrations total) |
| Code style | `composer format` / `pint --test` | **Passed** (`{"tool":"pint","result":"passed"}`) |
| Static analysis | `phpstan analyse --memory-limit=1G` (Larastan level 6) | **Passed** (`481/481 [============================] 100% [OK] No errors`) |
| Full test suite | `$env:QA_SKIP_CONCURRENCY='1'; composer check` | **Passed** — **276 passed, 7 skipped (`ConcurrencyTest`), 0 failed (2,907 assertions)** in `160.15s` |
| Financial Reconciliation | `Tests\Feature\Qa\FinancialReconciliationTest` | **Passed (8/8)** — all 30 SQL financial invariants verified |
| Performance / N+1 guard | `Tests\Feature\Performance\QueryCountTest` | **Passed (7/7)** — flat/bounded query counts on every page |
| Architecture guard | `Tests\Architecture\ModuleBoundaryTest` | **Passed (3/3)** — zero cross-module violations |
| Route auth guard | `Tests\Feature\AdminManagement\AdminRouteGuardTest` | **Passed (3/3)** — all `/admin/product-discounts*` routes verified guarded |

### New Batch 4 Tests (`Tests\Feature\Storefront\Batch4ProductDiscountsAndCouponTest` — 2 tests, 86 assertions)
1. `percentage_fixed_precedence_dates_capping_countdown_and_admin_crud_with_integrity`:
   - Tests Admin CRUD + AuditLog recording; active overlap rejection; service + DB composite FK mismatch rejection; Admin fixed-exceeds-retail guard; unit-specific (`-50.000 ₫` with `ends_at`) overriding product-wide (`-5%` without `ends_at`) without stacking; storefront display (`-5%`, `95.000 ₫`, `100.000 ₫`, countdown rendered strictly when `ends_at` set and never faked); runtime dynamic capping against lower wholesale price (`0 ₫`, `wasCapped = true`); future/expired/inactive rejection; toggle & delete.
2. `product_discount_combines_with_one_coupon_forbids_multiple_coupons_and_preserves_order_snapshots`:
   - Tests `-10%` product discount (`2 × 100.000 ₫ = 200.000 ₫`, discount `20.000 ₫`, `line_total = 180.000 ₫`) combined with ONE valid coupon `COMBO10` (`10%` on `180.000 ₫ = 18.000 ₫`, `net_amount = 162.000 ₫`, `grand_total = 162.000 ₫`); verifies Mini Cart JSON, Cart page, and Checkout separated discount rows; rejects multi-coupon inputs (`COMBO10,CHAO2026` and `promo_codes[]`); verifies deleting the live `product_discounts` row leaves persisted order & order-item snapshots completely immutable.

---

## 4. Desktop & Mobile UI Verification Notes

Screenshots captured from live local server (`http://127.0.0.1:8768`) under `docs/improvements/reports/batch-4-screenshots/`:
- **`home-desktop-1920.png`:** Products without active discounts render normally with zero fake badges or fake countdowns; header, slider, service strip, and stock badges remain intact.
- **`product-detail-desktop-1920.png` & `product-detail-mobile-390.png`:** Unit selector, tinted specs panel, 4 service tiles, and description tabs render cleanly with zero layout regressions; active discount badges, strikethrough original prices, and `data-countdown-end` countdown markup verified in `Batch4ProductDiscountsAndCouponTest`.

---

## 5. Remaining Visual Differences, Risks & Readiness for Batch 5

### Remaining Items (Batch 5 Scope Only)
- **Batch 5 (Phase F: Wishlist + Final Verification):**
  - 1 additive migration (`33 → 34`): `create_wishlists_table` (unique `(customer_id, product_id)`, cascading FKs).
  - Header Wishlist heart icon + counter badge.
  - Heart toggle button on `<x-storefront.product-card>` (`:show-wishlist="true"`) and Product Detail.
  - `/yeu-thich` wishlist page showing current prices, active discounts, stock availability, add-to-cart, remove, empty state, and safe handling of inactive/soft-deleted products.
  - Guest session wishlist + automatic merge into customer DB wishlist on login (no duplicates, preserves existing items).
  - Full final regression & visual verification pass across all 5 batches.

### Risks / Notes Before Batch 5
- **No blockers.** All 33 migrations, `FinancialReconciliationTest`, `QueryCountTest`, `ModuleBoundaryTest`, `AdminRouteGuardTest`, and all 276 passing tests are green with zero regressions.
- Ready to begin **Batch 5** upon explicit PM/BA approval.
