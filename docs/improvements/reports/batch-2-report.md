# Batch 2 PM Review Report — Header Mini Cart, Cart Polish & Unit-Isolated Stock Availability

- **Date:** 2026-12-12
- **Scope:** Batch 2 ONLY — **Phase C** (Header Mini Cart Drawer & `/gio-hang` Cart Page Polish) + **Phase G** (Unit-Isolated Stock Availability)
- **Database Migrations:** **31** (confirmed unchanged; 0 schema changes in Batch 2)
- **Batch 3–5 Work:** None started (strictly isolated to Batch 2)

---

## 1. Summary of Completed Features

### Phase G — Unit-Isolated Stock Availability
- **Inventory Contracts & Queries:**
  - Added `StockQuery::sellableAvailability(int $variantUnitId): int` and `StockQuery::sellableAvailabilityMany(array $variantUnitIds): array` to `app/Modules/Inventory/Contracts/StockQuery.php` and implemented them in `app/Modules/Inventory/Services/InventoryQueryService.php`.
  - Queries strictly exact `inventory_batch_balances.product_variant_unit_id` rows in the default warehouse using a single batched SQL query (zero N+1 growth, zero cross-module model imports).
  - Excludes `BLOCKED`, `EXPIRED`, `DEPLETED` batch statuses, subtracts `reserved_quantity` (`on_hand_quantity - reserved_quantity`), excludes expired batches, and excludes batches violating `products.min_shelf_life_days` (`expires_on >= DATE_ADD(today, INTERVAL COALESCE(products.min_shelf_life_days, 0) DAY)`), while permitting `expires_on IS NULL` per the fallback policy.
  - **Zero automatic unit conversion:** e.g., when `CARTON = 1` and `CAN = 0`, `CARTON` resolves to `1` (`Còn hàng`) and `CAN` resolves to `0` (`Hết hàng`). Explicit staff conversion workflows remain completely untouched.
- **FEFO Allocation, Cart & Checkout Enforcement:**
  - Aligned `StockAllocationService::selectFefoCandidateBalances()` with `products.min_shelf_life_days`.
  - Updated `CartService` (`addItem`, `updateItem`, `mergeGuestCartIntoCustomer`, batched `buildCartData`) and online `SaleQuoteService::quote()` to enforce `sellableAvailability` so unavailable, blocked, expired, or short-shelf-life units cannot be added to cart or checked out.
  - Preserved POS `StockAllocationService::issueImmediate()` error semantics (`inventory.insufficient_stock`) so `InventoryIntegrityTest` passes untouched.
- **Storefront Availability Gate & Badges:**
  - Enforced the 5-condition gate (`product.status = ACTIVE`, `variant.status = ACTIVE`, `unit.is_active = true`, `unit.is_sellable_online = true`, `sellableAvailability(unitId) > 0`) in `StorefrontCatalogService::cards()` (batched) and `CatalogController::show()` (batched).
  - Wired real `Còn hàng` / `Hết hàng` badges into `<x-storefront.product-card>` on Homepage (`/`), Product Listing (`/san-pham`), and Product Detail (`/san-pham/{slug}`, dynamically per selling unit), hiding/disabling add-to-cart actions for unavailable units.

### Phase C — Header Mini Cart Drawer & Shopping Cart Page Polish
- **Single Cart System Reused:** Reused `CartServiceContract` / `CartService` and existing `carts` / `cart_items` tables (no second cart system created).
- **Mini Cart Endpoint & AJAX Flows:**
  - Added `GET /gio-hang/mini` (`cart.mini`) in `app/Modules/Sales/Routes/storefront.php` and `CartController::mini()` in `app/Modules/Sales/Http/Controllers/Storefront/CartController.php`.
  - All JSON cart endpoints (`mini`, `addItem`, `updateItem`, `removeItem`, `clear`) return server-recalculated totals, free-shipping progress (`shipping.free_threshold`), unavailable notices, item flags (`is_available`, `available_quantity`), and Blade-rendered partial HTML (`resources/views/storefront/partials/mini-cart-body.blade.php`), CSRF-protected for both guests and authenticated customers.
- **Header Mini Cart Drawer (`images/` File 6):**
  - Right slide-in drawer (`460px` desktop, `100%` mobile) triggered by clicking the header cart icon or subtotal summary (`resources/views/components/layouts/storefront.blade.php` + `resources/js/storefront/app.js` + `resources/css/storefront/app.css`).
  - Displays free-shipping progress notice, thumbnails, product names, selected selling unit & variant, inline `− 1 +` quantity controls, unit price, line subtotal, remove action, total quantity & VND subtotal (synced live to header `[data-cart-count]` and `[data-cart-total]`), View Cart & Checkout/Login CTAs, empty state, and safe handling of deactivated/out-of-stock items.
  - Kept `CartServiceProvider` header badge query O(1) so `QueryCountTest` passes with zero growth on all pages.
- **Shopping Cart Page Polish (`/gio-hang`, `images/` File 2):**
  - Updated `resources/views/storefront/cart/index.blade.php` with free-shipping progress banner (`#FFF9FA`/`#F1DCE2`, green when qualified), `64×64` thumbnails, `− 1 +` stepper (`data-qty-stepper`), unavailable item alerts/badges, and 73/27 two-column `.cart-layout`.

---

## 2. File Inventory & Migration Confirmation

- **Migration count:** `31` (`(Get-ChildItem database\migrations\*.php).Count = 31` — unchanged from baseline).

### Batch 2 Added Files
- `resources/views/storefront/partials/mini-cart-body.blade.php`
- `tests/Feature/Storefront/Batch2MiniCartAndStockAvailabilityTest.php`
- `docs/improvements/reports/batch-2-report.md`
- `docs/improvements/reports/batch-2-screenshots/home-desktop-1920.png`
- `docs/improvements/reports/batch-2-screenshots/product-detail-desktop-1920.png`
- `docs/improvements/reports/batch-2-screenshots/product-detail-mobile-390.png`
- `docs/improvements/reports/batch-2-screenshots/cart-desktop-1920.png`

### Batch 2 Modified Files
- `app/Modules/Inventory/Contracts/StockQuery.php`
- `app/Modules/Inventory/Services/InventoryQueryService.php`
- `app/Modules/Inventory/Services/StockAllocationService.php`
- `app/Modules/Cart/DTOs/CartData.php`
- `app/Modules/Cart/DTOs/CartItemData.php`
- `app/Modules/Cart/Services/CartService.php`
- `app/Modules/Sales/DTOs/StorefrontProductCardData.php`
- `app/Modules/Sales/Services/StorefrontCatalogService.php`
- `app/Modules/Sales/Providers/SalesServiceProvider.php`
- `app/Modules/Sales/Services/SaleQuoteService.php`
- `app/Modules/Sales/Routes/storefront.php`
- `app/Modules/Sales/Http/Controllers/Storefront/CartController.php`
- `app/Modules/Sales/Http/Controllers/Storefront/CatalogController.php`
- `app/Modules/Sales/Http/Controllers/Storefront/CheckoutController.php`
- `resources/views/components/layouts/storefront.blade.php`
- `resources/views/storefront/home.blade.php`
- `resources/views/storefront/catalog/index.blade.php`
- `resources/views/storefront/catalog/show.blade.php`
- `resources/views/storefront/cart/index.blade.php`
- `resources/views/storefront/checkout/index.blade.php`
- `resources/css/storefront/app.css`
- `resources/js/storefront/app.js`
- `tests/Feature/Storefront/Batch1HomepageSliderBannerTest.php` (updated Batch 1 product card test to seed real stock so real `Còn hàng` badge renders while Batch 3/5 badges stay absent)
- `docs/PROJECT_PROGRESS.md`
- `docs/CHANGELOG.md`

### Workspace `git diff --stat` (Cumulative Batch 1 + Batch 2 uncommitted changes)
```text
 27 files changed, 1498 insertions(+), 347 deletions(-)
```
*(Plus untracked new files from Audit, Batch 1, and Batch 2: `database/seeders/BannerDemoSeeder.php`, `docs/improvements/`, `docs/ui-validation/batch1/`, `resources/views/components/storefront/product-card.blade.php`, `resources/views/storefront/partials/mini-cart-body.blade.php`, `tests/Feature/Storefront/Batch1HomepageSliderBannerTest.php`, `tests/Feature/Storefront/Batch2MiniCartAndStockAvailabilityTest.php`.)*

---

## 3. Automated Verification Results (Observed After Final Code Edit)

| Check | Command | Result |
|---|---|---|
| Frontend build | `npm run build` | **Passed** (`✓ built in 2.46s`; `app-D0hNsqNE.css` 285.11 kB, `app-D1BaL88a.js` 5.85 kB) |
| Code style | `composer format` / `pint --test` | **Passed** (`{"tool":"pint","result":"passed"}`) |
| Static analysis | `phpstan analyse --memory-limit=1G` (Larastan level 6) | **Passed** (`471/471 [============================] 100% [OK] No errors`) |
| Full test suite | `$env:QA_SKIP_CONCURRENCY='1'; composer check` | **Passed** — **272 passed, 7 skipped (`ConcurrencyTest`), 0 failed (2,728 assertions)** in `153.99s` |
| Architecture guard | `Tests\Architecture\ModuleBoundaryTest` | **Passed (3/3)** — zero cross-module boundary violations |
| Performance / N+1 guard | `Tests\Feature\Performance\QueryCountTest` | **Passed (7/7)** — flat/bounded query counts on Homepage, Catalog, Product Detail, Cart, Checkout, Account, Admin, POS, and all 16 Reports |

### New Batch 2 Tests (`Tests\Feature\Storefront\Batch2MiniCartAndStockAvailabilityTest` — 4 tests, 68 assertions)
1. `unit_isolated_stock_availability_never_converts_between_carton_and_can` — verifies `CARTON = 1`, `CAN = 0`, batched `sellableAvailabilityMany()`, card/detail badges, 422 rejection (`cart.out_of_stock`) when adding `CAN`, and successful add for `CARTON`.
2. `sellable_availability_excludes_blocked_expired_depleted_reserved_and_min_shelf_life_batches` — verifies `BLOCKED`, `EXPIRED`, `DEPLETED`, expired-date, `min_shelf_life_days`-violating, and reserved quantities are excluded while `expires_on IS NULL` fallback is allowed.
3. `mini_cart_ajax_workflow_free_shipping_and_cart_page_for_guest_and_customer` — verifies `GET /gio-hang/mini` empty state, AJAX add/update/remove, live subtotal & free-shipping progress transition (`remaining` → `qualified`), `/gio-hang` 73/27 layout + stepper + progress bar, and authenticated customer checkout CTA.
4. `unavailable_and_deactivated_cart_items_are_handled_safely_and_blocked_at_checkout` — verifies blocked stock after cart add flags `is_available = false` and blocks `POST /thanh-toan` (0 orders created), and deactivated products are safely excluded from subtotal with an explicit notice on both Mini Cart and `/gio-hang`.

---

## 4. Desktop & Mobile UI Verification Notes

Screenshots captured from live local server (`http://127.0.0.1:8766`) and saved in `docs/improvements/reports/batch-2-screenshots/`:
- **`home-desktop-1920.png`:** Header displays live `0 ₫` / `Giỏ hàng` next to cart icon badge; every product card displays clean green `Còn hàng` pill badge below price; hero slider, service strip, and banners remain intact.
- **`product-detail-desktop-1920.png`:** Two-column layout with primary image card, unit selector card showing SKU, `Còn hàng` badge, condensed green price, `− 1 +` pill stepper, teal `"Thêm vào giỏ"` AJAX button, and Related Products reusing `<x-storefront.product-card>` with real stock badges.
- **`product-detail-mobile-390.png`:** Responsive single-column stacking of gallery, unit option card, and related product card. *(Environment note: desktop headless Chrome on Windows enforces a ~500px minimum window width, so `--window-size=390` clips the right edge of the viewport capture.)*
- **`cart-desktop-1920.png`:** Clean empty cart state with header `0 ₫` summary and primary CTA.

---

## 5. Remaining Visual Differences, Risks & Readiness for Batch 3

### Remaining Visual Differences (Intentionally Deferred to Batches 3–5)
- **Batch 3 (Product Discounts & Single-Coupon Combination):** Discount badges (`-5%` / `-5.000₫`), strikethrough original prices, valid expiration countdowns, coupon input on `/gio-hang`, and separated product-discount vs single-coupon summary lines on Cart/Checkout.
- **Batch 4 (Multi-image Product Management & Storefront Gallery):** Secondary product thumbnail strip and click-to-switch main gallery image on Product Detail (`images/` File 5), plus Admin multi-image upload/reorder/primary selection UI.
- **Batch 5 (Wishlist & Directional Related Products):** Heart icon + counter in header, heart toggle button on product cards & product detail, `/yeu-thich` wishlist page, and Admin-configured horizontal Related Products slider.

### Risks / Notes Before Batch 3
- **No blockers.** Baseline migrations (`31`), `ModuleBoundaryTest`, `QueryCountTest`, and all existing QA/Security/E2E/Sales/POS tests pass with zero regressions.
- Note that `ConcurrencyTest` (7 multi-process tests) remains skipped under `QA_SKIP_CONCURRENCY=1` per Windows XAMPP environment baseline; can be run standalone on demand without `QA_SKIP_CONCURRENCY`.
- Ready to begin **Batch 3** upon explicit PM/BA approval.
