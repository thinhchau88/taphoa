# Batch 3 PM Review Report — Multi-Image Products, Product Detail Polish & Directional Related Products

- **Date:** 2026-12-12
- **Scope:** Batch 3 ONLY — **Phase E** (Multi-Image Products & Product Detail Polish matching `images/` File 5) + **Phase H** (Directional Related Products)
- **Database Migrations:** **32** (+1 additive migration `2026_12_12_000910_create_product_relations_table`; `product_images` reused with zero schema changes)
- **Batch 4–5 Work:** None started (strictly isolated to Batch 3)

---

## 1. Summary of Completed Features

### Database (1 Additive Migration: 31 → 32)
- Added `database/migrations/2026_12_12_000910_create_product_relations_table.php` (`id`, `product_id` FK `ON DELETE CASCADE`, `related_product_id` FK `ON DELETE CASCADE`, `sort_order`, `created_at`; unique `uq_product_relations_pair (product_id, related_product_id)`; index `idx_product_relations_product_sort (product_id, sort_order, id)`; check constraint `chk_product_relations_no_self CHECK (product_id <> related_product_id)`).
- Verified `migrate`, `migrate:rollback --step=1`, and `migrate` cleanly on MariaDB 10.4.32.
- Reused existing `product_images` table with **zero schema changes**.

### Phase E — Multi-Image Products & Product Detail Polish (`images/` File 5)
- **Backend (`Product` module):**
  - Extended `ProductCatalog` / `ProductService` with `setPrimaryImage()`, `reorderImages()`, `replaceImage()`, and hardened `addImage()` / `removeImage()`.
  - Transactionally guarantees **exactly one** `is_primary = true` per product whenever `>= 1` images exist (first image auto-marked primary; setting primary flips all others to `false`; deleting the primary image automatically promotes the next image by `sort_order ASC, id ASC`).
  - Stable `sort_order` assignment and deterministic reordering.
  - Reference-safe storage cleanup (`deleteMediaIfUnreferenced()`): before deleting any physical file on `replaceImage()` or `removeImage()`, checks whether any other `product_images` row references the same `path` and deletes from `media_disk` only when unreferenced.
  - Existing single-image products remain 100% compatible.
- **Admin (`/admin/products/{id}/edit`):**
  - Added guarded routes (`permission:products.update`): `POST images`, `PATCH images/{imageId}/primary`, `PATCH images/reorder`, `POST images/{imageId}/replace`, `DELETE images/{imageId}`.
  - Added dedicated **Hình ảnh sản phẩm** manager card with multi-file upload, live `FileReader` thumbnail preview before saving, primary badge & set-primary action, `sort_order` inputs + save order, replace-image with live preview, and delete action (validated: `image`, `mimes:jpg,jpeg,png,webp`, `max:3072`).
- **Storefront (`/san-pham/{slug}`):**
  - Implemented fixed-aspect square main gallery stage (`object-fit: contain`, zero distortion/CLS) + clickable `74×74` thumbnail switcher (`[data-gallery-thumb]`, hidden cleanly for single-image products).
  - Completed remaining `images/` File 5 Product Detail sections: tinted specifications/attributes panel (`#F2F6F6`), 4 service commitment tiles, and `"Mô tả sản phẩm"` / `"Thông số chi tiết"` tab bar.

### Phase H — Directional Related Products
- **Backend & Admin:**
  - Added `ProductRelation` model and `RelatedProductLinkData` DTO.
  - Implemented directional CRUD on `ProductCatalog` / `ProductService`: `listRelatedProductsAdmin()`, `listActiveRelatedProducts()`, `listRelatedCandidates()`, `addRelatedProduct()`, `removeRelatedProduct()`, `reorderRelatedProducts()`, `syncRelatedProducts()`.
  - Enforces **directional** links (A → B does not create B → A), rejects self-references (`product.related_self_forbidden` + DB `CHECK`) and duplicates (`product.related_duplicate` + DB `UNIQUE`).
  - Added guarded Admin routes (`POST related`, `PATCH related/reorder`, `DELETE related/{relatedProductId}`) and **Sản phẩm liên quan** card on `/admin/products/{id}/edit` displaying status badges (`Đang bán`, `Ngừng bán`, `Đã xóa tạm`) for historical rows.
- **Storefront (`/san-pham/{slug}`):**
  - Updated `StorefrontCatalogService::relatedProducts()` to query `product_relations` ordered by `sort_order ASC, id ASC`, excluding inactive and soft-deleted products while preserving historical rows in DB/Admin.
  - Rendered as a horizontal scrollable/snapping slider/carousel (`[data-related-slider]`, prev/next arrows, responsive desktop/tablet/mobile) reusing `<x-storefront.product-card>` with batched stock availability.
  - **Entire Related Products section is hidden** when zero active related products exist.

---

## 2. File Inventory & Migration Confirmation

- **Migration count:** **32** (`(Get-ChildItem database\migrations\*.php).Count = 32`).

### Batch 3 Added Files
- `database/migrations/2026_12_12_000910_create_product_relations_table.php`
- `app/Modules/Product/Models/ProductRelation.php`
- `app/Modules/Product/DTOs/RelatedProductLinkData.php`
- `tests/Feature/Storefront/Batch3ProductImagesAndRelatedProductsTest.php`
- `docs/improvements/reports/batch-3-report.md`
- `docs/improvements/reports/batch-3-screenshots/product-detail-desktop-1920.png`
- `docs/improvements/reports/batch-3-screenshots/product-detail-mobile-390.png`

### Batch 3 Modified Files
- `app/Modules/Product/Contracts/ProductCatalog.php`
- `app/Modules/Product/Services/ProductService.php`
- `app/Modules/Product/Routes/admin.php`
- `app/Modules/Product/Http/Controllers/Admin/ProductController.php`
- `app/Modules/Product/Http/Requests/StoreProductRequest.php`
- `app/Modules/Product/Http/Requests/UpdateProductRequest.php`
- `app/Modules/Sales/Services/StorefrontCatalogService.php`
- `resources/views/admin/product/form.blade.php`
- `resources/views/storefront/catalog/show.blade.php`
- `resources/css/storefront/app.css`
- `resources/js/storefront/app.js`
- `docs/PROJECT_PROGRESS.md`
- `docs/CHANGELOG.md`

### Batch 3 `git diff --stat` (tracked files modified since Batch 2 commit `c4746b5`)
```text
 app/Modules/Product/Contracts/ProductCatalog.php   |  48 +++
 .../Http/Controllers/Admin/ProductController.php   | 167 ++++++++-
 .../Product/Http/Requests/StoreProductRequest.php  |   2 +-
 .../Product/Http/Requests/UpdateProductRequest.php |   2 +-
 app/Modules/Product/Routes/admin.php               |  29 ++
 app/Modules/Product/Services/ProductService.php    | 377 ++++++++++++++++++++-
 .../Sales/Services/StorefrontCatalogService.php    |  18 +-
 resources/css/storefront/app.css                   |  64 +++-
 resources/js/storefront/app.js                     |  67 ++++
 resources/views/admin/product/form.blade.php       | 263 +++++++++++++-
 resources/views/storefront/catalog/show.blade.php  | 211 +++++++++++-
 11 files changed, 1185 insertions(+), 63 deletions(-)
```
*(Plus `docs/PROJECT_PROGRESS.md`, `docs/CHANGELOG.md`, and the 7 untracked Batch 3 files listed above.)*

---

## 3. Automated Verification Results (Observed After Final Code Edit)

| Check | Command | Result |
|---|---|---|
| Frontend build | `npm run build` | **Passed** (`✓ built in 3.53s`; `app-ss5VhzFz.css` 288.87 kB, `app-BluDrgWC.js` 7.21 kB) |
| Migration up/down/up | `php artisan migrate` / `migrate:rollback --step=1` / `migrate` | **Passed** (`32` migrations total) |
| Code style | `composer format` / `pint --test` | **Passed** (`{"tool":"pint","result":"passed"}`) |
| Static analysis | `phpstan analyse --memory-limit=1G` (Larastan level 6) | **Passed** (`473/473 [============================] 100% [OK] No errors`) |
| Full test suite | `$env:QA_SKIP_CONCURRENCY='1'; composer check` | **Passed** — **274 passed, 7 skipped (`ConcurrencyTest`), 0 failed (2,821 assertions)** in `159.73s` |
| Architecture guard | `Tests\Architecture\ModuleBoundaryTest` | **Passed (3/3)** — zero cross-module violations |
| Route auth guard | `Tests\Feature\AdminManagement\AdminRouteGuardTest` | **Passed** — all new Admin image & related routes verified guarded by `auth:admin` + `permission:products.update` |
| Performance / N+1 guard | `Tests\Feature\Performance\QueryCountTest` | **Passed (7/7)** — flat/bounded query counts on every storefront, admin, POS, and report page |

### New Batch 3 Tests (`Tests\Feature\Storefront\Batch3ProductImagesAndRelatedProductsTest` — 2 tests, 93 assertions)
1. `multi_image_upload_primary_uniqueness_reorder_replace_safe_cleanup_and_storefront_gallery`:
   - Rejects invalid non-image uploads; verifies single-image compatibility (no thumbnail strip on storefront); verifies multi-image upload maintains strictly 1 primary & stable `sort_order`; verifies `setPrimaryImage()`, `reorderImages()`, and multi-thumbnail + File 5 sections rendering on storefront; verifies `replaceImage()` removes old unreferenced file; verifies shared-path safety (deleting primary promotes next image and preserves file while still referenced by another product, then deletes file only when last reference is removed).
2. `directional_related_products_validation_ordering_slider_and_lifecycle_safety`:
   - Rejects self-reference at HTTP/service level AND DB `CHECK` constraint; rejects duplicates (`product.related_duplicate`); verifies directional asymmetry (A → [B, C], B has 0 relations and hides `.related-slider`); verifies reordering (`[C, B]`) and storefront horizontal slider rendering reusing `<x-storefront.product-card>` with real `Còn hàng`/`Hết hàng` badges; verifies inactive + soft-deleted related products remain preserved in DB & Admin view while being safely excluded from storefront (hiding `.related-slider`); verifies Admin removal.

---

## 4. Desktop & Mobile UI Verification Notes

Screenshots captured from live local server (`http://127.0.0.1:8767`) under `docs/improvements/reports/batch-3-screenshots/`:
- **`product-detail-desktop-1920.png`:** Matches `images/` File 5 closely — bordered square gallery stage (single-image product hides thumbnail strip cleanly), right-side unit selector with SKU + `Còn hàng` pill + `− 1 +` stepper + teal CTA, `#F2F6F6` tinted `"Thông tin sản phẩm"` specs panel, 4 bordered service tiles, `"Mô tả sản phẩm"` / `"Thông số chi tiết"` tab bar, and Related Products section cleanly hidden when 0 relations are configured.
- **`product-detail-mobile-390.png`:** Single-column stacking of gallery, unit selector, tinted specs panel, 2×2 service tiles grid, and tabs. *(Environment note: desktop headless Chrome on Windows enforces a ~500px minimum window width, causing right-edge viewport crop on `--window-size=390` captures.)*

---

## 5. Pre-Batch 4 Prep — Exact Files to Be Modified in Batch 4 (Phase D: Product-Level Discounts & Single-Coupon Combination)

For PM/BA review before approving Batch 4 (1 additive migration `32 → 33`: `create_product_discounts_table` with composite/service integrity guaranteeing `product_variant_unit_id` belongs to `product_id`, zero changes to `orders`/`order_items` field semantics per approved Section 1 financial model):

### Database (New Migration)
- `database/migrations/2026_12_12_000920_create_product_discounts_table.php` (new)

### `Promotion` Module
- `app/Modules/Promotion/Models/ProductDiscount.php` (new)
- `app/Modules/Promotion/DTOs/ProductDiscountData.php` (new)
- `app/Modules/Promotion/DTOs/ResolvedProductDiscount.php` (new)
- `app/Modules/Promotion/Contracts/ProductDiscountResolver.php` (new — single-unit & batched resolution, unit-specific > product-level priority, deterministic overlap conflict logging, dynamic capping at `resolvedUnitPrice` with warning log)
- `app/Modules/Promotion/Contracts/ProductDiscountAdmin.php` (new — Admin CRUD + overlap/scope validation)
- `app/Modules/Promotion/Services/ProductDiscountService.php` (new)
- `app/Modules/Promotion/Services/PromotionService.php` (modify — evaluate single coupon strictly on post-product-discount eligible subtotal without double-deducting, enforce single coupon per order & non-negative total)
- `app/Modules/Promotion/Contracts/PromotionDirectory.php` & `app/Modules/Promotion/DTOs/PromotionLineInput.php` (modify if needed to pass discounted unit/line amounts cleanly)
- `app/Modules/Promotion/Http/Controllers/Admin/ProductDiscountController.php` (new)
- `app/Modules/Promotion/Http/Requests/SaveProductDiscountRequest.php` (new)
- `app/Modules/Promotion/Routes/admin.php` (modify — add guarded `product-discounts` CRUD routes under `permission:promotion.manage`)
- `app/Modules/Promotion/Providers/PromotionServiceProvider.php` (modify — bind `ProductDiscountResolver` & `ProductDiscountAdmin`)

### `Cart` Module
- `app/Modules/Cart/DTOs/CartItemData.php` & `app/Modules/Cart/DTOs/CartData.php` (modify — add additive `originalUnitPrice`, `productDiscountAmount`, `discountLabel`, `discountEndsAtIso`, `itemsGrossSubtotal`, `productDiscountTotal` fields with safe defaults)
- `app/Modules/Cart/Services/CartService.php` (modify — resolve product-level discounts against `PricingService` resolved selling price via batched `ProductDiscountResolver`)

### `Sales` & `Checkout` Module
- `app/Modules/Sales/DTOs/StorefrontProductCardData.php` & `StorefrontProductDetailData.php` (modify — carry optional resolved `discount` display data)
- `app/Modules/Sales/Services/StorefrontCatalogService.php` & `app/Modules/Sales/Providers/SalesServiceProvider.php` (modify — batched product discount resolution for cards & detail units without N+1)
- `app/Modules/Sales/Services/SaleQuoteService.php` (modify — apply product-level discount to `gross_amount` → `line_total = gross_amount - product_discount_amount`, preserve `discountAmount` snapshot, allocate single coupon to `order_discount_allocated` → `net_amount = line_total - order_discount_allocated`, guarantee non-negative totals and zero double deduction)
- `app/Modules/Sales/Http/Controllers/Storefront/CartController.php` (modify — expose original/discounted prices & labels in Mini Cart JSON + Cart page)
- `app/Modules/Sales/Http/Controllers/Storefront/CheckoutController.php` (modify — evaluate single coupon on post-product-discount eligible subtotal, display separate gross subtotal / product discount / coupon discount / shipping / grand total summary)

### Views, Assets & Admin Menu
- `resources/views/admin/product-discount/` (`index.blade.php`, `form.blade.php` — new)
- `config/navigation.php` (add Admin sidebar entry under Promotions)
- `resources/views/storefront/home.blade.php`, `catalog/index.blade.php`, `catalog/show.blade.php`, `partials/mini-cart-body.blade.php`, `cart/index.blade.php`, `checkout/index.blade.php` (wire consistent original price, discounted price, `-X%`/`-X.000₫` badge, and real-expiration-only JS countdown)
- `resources/js/storefront/app.js` & `resources/css/storefront/app.css` (visual-only countdown timer that stops/hides at expiration + discount styling)

### Tests
- `tests/Feature/Storefront/Batch4ProductDiscountsAndCouponTest.php` (new — percentage/fixed discounts, unit-specific vs product-level priority, start/end dates, dynamic capping at `0₫`, product discount + 1 coupon combination, multi-coupon rejection, order snapshot immutability, refund/cancellation reconciliation)

---

**No blockers.** Ready to begin **Batch 4** upon explicit PM/BA approval.
