# Batch 5 (Final) PM Review Report — Wishlist & Full End-to-End Verification

- **Date:** 2026-12-12
- **Scope:** Batch 5 (FINAL BATCH) — **Phase F** (Wishlist / Favorite Products) + Full Regression, Concurrency & Visual Verification
- **Database Migrations:** **34** (+1 additive migration `2026_12_12_000930_create_wishlists_table`; total +3 additive tables across Batches 1–5: `product_relations`, `product_discounts`, `wishlists`)
- **All 5 Project Improvement Batches (Phases A–H):** **Completed & Verified**

---

## 1. Summary of Completed Features

### Database (1 Additive Migration: 33 → 34)
- Added `database/migrations/2026_12_12_000930_create_wishlists_table.php`:
  - Columns: `id`, `customer_id`, `product_id`, `created_at`.
  - Unique constraint `uq_wishlists_customer_product (customer_id, product_id)` preventing duplicates at DB level.
  - Index `idx_wishlists_customer_created (customer_id, created_at, id)`.
  - Cascading FKs (`fk_wishlists_customer_id → customers.id`, `fk_wishlists_product_id → products.id`, `ON DELETE CASCADE`).
- Verified `migrate`, `migrate:rollback --step=1`, and `migrate` cleanly on MariaDB 10.4.32.
- Updated `docs/data-dictionary.md` and `docs/database-erd.md` with full schema & Mermaid ERD coverage for all 3 additive improvement tables (`product_relations`, `product_discounts`, `wishlists`).

### Phase F — Wishlist / Favorite Products (`Customer`, `Auth`, `Product`, `Sales`)
- **Backend (`Customer` module):**
  - Added `Wishlist` model, `WishlistContract`, and `WishlistService`.
  - Authenticated customers persist favorites in `wishlists` (duplicate-safe, strictly owner-scoped via `customer_id`).
  - Guest users persist favorites in session (`wishlist_product_ids`) and **automatically merge into DB on login & registration** (`LoginController`, `RegisterController`) without duplicates and without removing existing customer favorites.
  - Registered a single per-request O(1) view composer in `CustomerServiceProvider` (cached on `$request->attributes`): 0 DB queries for guests and 1 query total per authenticated request, preserving `QueryCountTest` budgets.
- **Storefront Routes & Catalog Integration (`Sales` & `Product` modules):**
  - Added `GET /yeu-thich` (`wishlist.index`), `POST /yeu-thich/toggle/{productId}` (`wishlist.toggle`), and `DELETE /yeu-thich/{productId}` (`wishlist.remove`) in `WishlistController`.
  - Added batched `ProductCatalog::findManyWithTrashed(array $productIds)` and `StorefrontCatalogService::wishlistEntries()`, reusing standard `cards()` pricing, discount, and unit-isolated stock availability resolution for active products.
- **Lifecycle Safety (per Section 6 of `IMPROVEMENT_AUDIT.md`):**
  - **Inactive (`status != 'ACTIVE'`):** DB row preserved; `/yeu-thich` renders an unavailable card showing `"Sản phẩm ngừng kinh doanh"` with disabled add-to-cart and an active Remove button.
  - **Soft-deleted (`deleted_at IS NOT NULL`):** DB row preserved; `/yeu-thich` renders an unavailable card showing `"Sản phẩm không còn tồn tại"` with disabled add-to-cart and an active Remove button (never crashes or 404s).
  - **Out of stock / Unavailable online:** displays `Hết hàng` / `Không bán online` badge with disabled add-to-cart.
- **Storefront UI:**
  - Header Wishlist heart icon + live counter badge (`data-wishlist-count`) in `components/layouts/storefront.blade.php`.
  - CSRF-protected AJAX heart toggle (`[data-wishlist-toggle]`) wired into `<x-storefront.product-card>` (`:show-wishlist="true"`) across Homepage, Catalog, Search, Related Products, and Product Detail (`"Thêm vào yêu thích"` / `"Đã lưu yêu thích"` button).
  - Wishlist link (`"Sản phẩm yêu thích"`) added to the customer account sidebar (`/account`).
  - Dedicated `/yeu-thich` page (`resources/views/storefront/wishlist/index.blade.php`) with product cards, unavailable item cards, Remove actions, and clean empty state.

### Concurrency Fix Uncovered During Final Verification
- Running the full unskipped `ConcurrencyTest` caught an InnoDB deadlock (`SQLSTATE 40001: 1213`) in `StockAllocationService::selectFefoCandidateBalances()` during the 6-client simultaneous checkout race because joining `products` and `product_variants` inside a `SELECT ... FOR UPDATE` query acquired exclusive locks on `products`/`product_variants` that collided with concurrent `order_items` FK shared locks.
- **Fix:** Moved the read-only `products.min_shelf_life_days` lookup into a separate non-locking query before `selectFefoCandidateBalances()`, so `FOR UPDATE` locks ONLY `inventory_batch_balances` and `inventory_batches`.
- **Result:** All **7/7** multi-process concurrency races in `ConcurrencyTest` now pass with **0 deadlocks**.

---

## 2. File Inventory & Migration Confirmation

- **Final migration count:** **34** (`(Get-ChildItem database\migrations\*.php).Count = 34`).

### Batch 5 Added Files
- `database/migrations/2026_12_12_000930_create_wishlists_table.php`
- `app/Modules/Customer/Models/Wishlist.php`
- `app/Modules/Customer/Contracts/WishlistContract.php`
- `app/Modules/Customer/Services/WishlistService.php`
- `app/Modules/Sales/DTOs/WishlistEntryData.php`
- `app/Modules/Sales/Http/Controllers/Storefront/WishlistController.php`
- `resources/views/storefront/wishlist/index.blade.php`
- `tests/Feature/Storefront/Batch5WishlistTest.php`
- `docs/improvements/reports/batch-5-report.md`
- `docs/improvements/reports/batch-5-screenshots/` (8 screenshots: `home-desktop-1920.png`, `home-mobile-390.png`, `catalog-desktop-1920.png`, `product-detail-desktop-1920.png`, `product-detail-mobile-390.png`, `cart-desktop-1920.png`, `wishlist-desktop-1920.png`, `wishlist-mobile-390.png`)

### Batch 5 Modified Files (`18` code/test files: `+308 / -15` lines + `4` doc files)
- `app/Modules/Auth/Http/Controllers/Storefront/LoginController.php`
- `app/Modules/Auth/Http/Controllers/Storefront/RegisterController.php`
- `app/Modules/Customer/Providers/CustomerServiceProvider.php`
- `app/Modules/Inventory/Services/StockAllocationService.php`
- `app/Modules/Product/Contracts/ProductCatalog.php`
- `app/Modules/Product/Services/ProductService.php`
- `app/Modules/Sales/Contracts/StorefrontCatalogQuery.php`
- `app/Modules/Sales/Routes/storefront.php`
- `app/Modules/Sales/Services/StorefrontCatalogService.php`
- `resources/css/storefront/app.css`
- `resources/js/storefront/app.js`
- `resources/views/components/layouts/storefront.blade.php`
- `resources/views/components/storefront/product-card.blade.php`
- `resources/views/storefront/account/index.blade.php`
- `resources/views/storefront/catalog/index.blade.php`
- `resources/views/storefront/catalog/show.blade.php`
- `resources/views/storefront/home.blade.php`
- `tests/Feature/Storefront/Batch1HomepageSliderBannerTest.php`
- `docs/data-dictionary.md`
- `docs/database-erd.md`
- `docs/PROJECT_PROGRESS.md`
- `docs/CHANGELOG.md`

---

## 3. Automated Verification Results (Observed After Final Code Edit)

| Check | Command | Exact Observed Result |
|---|---|---|
| Frontend build | `npm run build` | **Passed** (`✓ built in 2.51s`; `app-BxJO26lF.css` 290.40 kB, `app-DGW84hkL.js` 8.88 kB) |
| Migration up/down/up | `php artisan migrate` / `migrate:rollback --step=1` / `migrate` | **Passed** (`34` migrations total) |
| Code style | `composer format` / `pint --test` | **Passed** (`{"tool":"pint","result":"passed"}`) |
| Static analysis | `phpstan analyse --memory-limit=1G` (Larastan level 6) | **Passed** (`486/486 [============================] 100% [OK] No errors`) |
| **Full test suite (incl. Concurrency)** | `$env:COMPOSER_PROCESS_TIMEOUT='900'; composer check` | **Passed** — **285 passed, 0 skipped, 0 failed (3,160 assertions)** in `343.92s` |
| Concurrency suite (`taphoa_test_conc`) | `Tests\Feature\Qa\ConcurrencyTest` | **Passed (7/7)** — 0 deadlocks across all 7 multi-process race tests |
| Financial Reconciliation | `Tests\Feature\Qa\FinancialReconciliationTest` | **Passed (8/8)** — all 30 SQL financial invariants verified |
| Performance / N+1 guard | `Tests\Feature\Performance\QueryCountTest` | **Passed (7/7)** — flat/bounded query counts on Homepage, Catalog, POS, Orders |
| Architecture guard | `Tests\Architecture\ModuleBoundaryTest` | **Passed (3/3)** — zero cross-module violations |
| Route auth guard | `Tests\Feature\AdminManagement\AdminRouteGuardTest` | **Passed (3/3)** — every admin/POS route verified guarded |
| Improvement Feature Tests | `Batch1` (4) + `Batch2` (4) + `Batch3` (2) + `Batch4` (2) + `Batch5` (2) | **Passed (14/14)** |

### New Batch 5 Tests (`Tests\Feature\Storefront\Batch5WishlistTest` — 2 comprehensive tests)
1. `guest_wishlist_toggles_displays_and_merges_into_customer_db_on_login_without_duplicates`:
   - Verifies guest AJAX toggle add/remove (CSRF-protected), session persistence, header badge count, `/yeu-thich` rendering with active discount & stock availability, and automatic deduplicated merge into `wishlists` upon login without removing customer's pre-existing DB favorites.
2. `authenticated_wishlist_persists_isolates_owners_and_handles_inactive_soft_deleted_and_out_of_stock_safely`:
   - Verifies DB persistence, duplicate prevention, cross-customer owner isolation (Customer B cannot see or delete Customer A's wishlist entries), safe rendering of inactive (`Sản phẩm ngừng kinh doanh`), soft-deleted (`Sản phẩm không còn tồn tại`), and out-of-stock (`Hết hàng`) items without 404/crash, removal of unavailable items, and clean empty state.

---

## 4. Final Desktop (1920px) & Mobile (390px) Visual Verification

All 8 screenshots captured from the live local server (`http://127.0.0.1:8769`) under `docs/improvements/reports/batch-5-screenshots/` and visually inspected:

| Screenshot | Verified Visual Elements |
|---|---|
| `home-desktop-1920.png` | Header account, wishlist heart (`0`) + cart (`0 ₫`); single top image-only slider (prev/next + dots, zero text overlays); 4-column service strip; 5-column product grid with square `1:1` images, heart icons, green `Còn hàng` badges, quick-add `+` buttons, AND active `-10%` badge + strikethrough `58.000 ₫` → `52.200 ₫` + live countdown (`Còn 14 ngày 04:34:02`) on Bánh ChocoPie Orion. |
| `home-mobile-390.png` | Responsive stacked header + search bar, image-only hero slider, vertically stacked 4 service items, 2-column product cards displaying `-10%`, heart icon, `Còn hàng`, and live countdown cleanly. |
| `catalog-desktop-1920.png` | Left filter sidebar (`Bộ lọc sản phẩm`) + 4-column product grid with consistent product cards (heart icon, quick-add `+`, `Còn hàng`, and `-10%` discount + live countdown on discounted product). |
| `product-detail-desktop-1920.png` & `product-detail-mobile-390.png` | Main gallery stage, unit selector with `Còn hàng` badge and `− 1 +` stepper, `"Thêm vào yêu thích"` pill button, tinted `#F2F6F6` attributes/specs panel, 4 service tiles, and description/specs tabs. |
| `cart-desktop-1920.png` | Clean empty cart state (`"Giỏ hàng đang trống"` + `"Khám phá sản phẩm"` CTA) with consistent header and footer (populated cart & Mini Cart drawer also verified in Batch 2 screenshots and `Batch2MiniCartAndStockAvailabilityTest` + `Batch4ProductDiscountsAndCouponTest`). |
| `wishlist-desktop-1920.png` & `wishlist-mobile-390.png` | Dedicated `/yeu-thich` layout with breadcrumb, `"Sản phẩm yêu thích (0)"` heading, clean empty-state card with heart-off icon, `"Khám phá sản phẩm"` CTA, and `"Tiếp tục mua sắm"` link. |

### Remaining Visual Differences vs Original Reference `images/` (Intentional / Environmental)
1. **Intentional single-store Vietnamese scope exclusions:** Marketplace/multi-vendor links, USD currency/language switchers, compare widget, product reviews/stars, and mobile-app download badges present in the reference theme remain intentionally omitted per approved scope (`docs/improvements/ui-ux-design-audit.md`).
2. **Demo imagery in local dev DB:** Sample product images seeded in local development are placeholder photos; real Vietnamese grocery photography is uploaded via Admin (`/admin/products`, `/admin/sliders`, `/admin/banners`).
3. **Headless Chrome minimum window width on Windows:** Capturing `--window-size=390,844` on Windows desktop Chrome enforces a ~500px OS minimum window frame width, causing a slight right-edge crop in raw desktop-headless PNG captures (`home-mobile-390.png`); CSS responsive breakpoints (`<= 640px` / `<= 768px`) and horizontal-overflow checks pass cleanly in DevTools device emulation and E2E tests.

---

## 5. Final Acceptance Criteria Checklist

Checked against all 18 Final Acceptance Criteria in the Project Improvement Specification and `docs/improvements/IMPROVEMENT_AUDIT.md`:

- [x] **1.** All available customer UI design references under `images/` reviewed and inventoried (`docs/improvements/ui-ux-design-audit.md`).
- [x] **2.** Major layout and component differences corrected across Header, Nav, Homepage, Catalog, Product Detail, Mini Cart, Cart, Checkout, Account, and Wishlist.
- [x] **3.** Homepage has **exactly one** top slider (`data-hero-slider`).
- [x] **4.** Slider supports multiple image-only slides with 10-second (`10000ms`) autoslide, manual navigation, pause-on-hover/focus, and zero text/CTA overlays.
- [x] **5.** Each slide has a configurable internal relative destination URL validated server-side (`^/[a-zA-Z0-9\-_/?=&%#]*$`) and Admin live preview/order/toggle/delete.
- [x] **6.** Banner locations (`HOME_TILE`, `HOME_WIDE`) render working sample data via strictly idempotent `BannerDemoSeeder` (never overwrites Admin edits; zero broken paths).
- [x] **7.** Header cart opens a functional slide-in Mini Cart drawer backed by the shared `CartService` (AJAX, CSRF-protected, guest & authenticated parity).
- [x] **8.** Products support multiple images, exactly one primary thumbnail (transactional uniqueness), display ordering, replace, remove with reference-safe file cleanup, Admin live preview, and full compatibility with existing single-image products.
- [x] **9.** Product-level `PERCENT` and `FIXED` discounts work at product-wide or selling-unit scope against resolved selling prices, with unit > product precedence, overlap rejection, composite FK integrity, and runtime dynamic capping (`>= 0`).
- [x] **10.** One valid coupon combines cleanly with product-level discounts (evaluated on post-product-discount `line_total`, zero double deduction, immutable order snapshots); multiple coupons are explicitly rejected.
- [x] **11.** Discount badges (`-X%` / `-X.000 ₫`), strikethrough original prices, discounted prices, and expiration-only JS countdowns display consistently across all storefront surfaces (zero fake countdowns).
- [x] **12.** Wishlist functionality works for both authenticated customers (DB-persisted, duplicate-safe, owner-scoped) and guests (session-backed + automatic merge on login/register) with safe lifecycle handling for inactive/soft-deleted/out-of-stock products.
- [x] **13.** Stock availability labels (`Còn hàng` / `Hết hàng`) reflect unit-isolated sellable inventory (`sellableAvailability` / `sellableAvailabilityMany`) with zero automatic unit conversion and block unavailable purchases.
- [x] **14.** Admin can configure directional related products (`product_relations`) with ordering, no self-references, and no duplicates.
- [x] **15.** Related products render in a horizontal slider on Product Detail using `<x-storefront.product-card>` and hide the entire section when zero active related products exist.
- [x] **16.** Existing checkout, pricing, multi-unit inventory, POS, payment, credit, and order workflows remain 100% functional (`FinancialReconciliationTest` 8/8, `ConcurrencyTest` 7/7).
- [x] **17.** All automated tests pass: **285 passed, 0 skipped, 0 failed (3,160 assertions)**, Pint clean, Larastan level 6 **486/486 files (0 errors)**.
- [x] **18.** Zero critical regressions remain; `docs/data-dictionary.md`, `docs/database-erd.md`, `docs/PROJECT_PROGRESS.md`, and `docs/CHANGELOG.md` are up to date.
