# Changelog

Significant changes per phase. Newest first.

## Admin Inventory History & Customer Account UX — Batch UX-2 (2026-12-16)

### Added
- **Inventory Transaction History Search & Clickable References (`/admin/inventory/transactions`):** extended `StockQuery::listTransactions()` and `InventoryQueryService::listTransactions()` with optional `search` (SQL product name / folded search name / SKU filter) and `dateFrom`/`dateTo` (converting shop local dates to UTC via `BusinessTime::utcRangeForDates()`); added filter bar in `resources/views/admin/inventory/transactions.blade.php` and permission-aware clickable links for `GOODS_RECEIPT` (`inventory.view`), `ORDER` (`order.view`), `STOCK_CONVERSION` (`inventory.convert`), and `STOCK_ADJUSTMENT` (`inventory.view`).
- **Sticky Consistent Customer Account Sidebar (`/account*` & logged-in `/yeu-thich`):** created reusable `<x-storefront.account-layout>` (`position: sticky` on desktop, compact responsive nav on mobile) and applied it uniformly across `account/index`, `account/orders`, `account/order-show`, `account/password`, and authenticated `wishlist/index`.
- **Color-Coded Order & Payment Status Badges:** added `.badge--warning`, `.badge--info`, `.badge--primary` tokens in `resources/css/storefront/app.css` and reusable `<x-storefront.status-badge>` component applied across Customer Order History, Order Detail (including payment transactions), and Public Order Tracking (including status timeline).
- **Tests & Report:** added `tests/Feature/Inventory/InventoryHistoryAndAccountUxTest.php` (2 tests, 75 assertions) and exported `docs/improvements/reports/batch-ux2-report.md`.

### Database
- No migrations (maintained at **38** migrations; 0 schema changes).

## Admin Product & Pricing UX — Batch UX-1 (2026-12-16)

### Added
- **Product List Thumbnail, Clickable Name & Batched Stock Column (`/admin/products`):** added `StockQuery::stockSummaryByUnits(array $variantUnitIds)` in `InventoryQueryService` (1 SQL query/page, zero N+1), injected `StockQuery` into `ProductController::index()`, and updated `resources/views/admin/product/index.blade.php` with `40×40` primary thumbnails (`media_disk` + `ti-package` fallback), clickable product names (when `products.update`), and a compact per-unit **Tồn kho** column (`Hết hàng (0)` badge & reserved stock indicator).
- **Bulk Related Products (`/admin/products/{id}/edit`):** added `ProductCatalog::addRelatedProducts()` in `ProductService` (transactional, rejects self-reference, skips already-linked IDs, audits via `AuditLogger` `product.related_added`), kept `ProductController::addRelatedProduct()` backward-compatible with single `related_product_id`, and upgraded `resources/views/admin/product/form.blade.php` with instant candidate search + multi-select checkboxes + selected counter.
- **Searchable Product Combobox on Pricing Setup (`/admin/price-lists/{id}`):** upgraded `resources/views/admin/pricing/items.blade.php` from a static `<select>` to a pure-JS searchable combobox filtering by product name, variant, unit, and SKU with keyboard navigation (`↑`/`↓`/`Enter`/`Esc`), clear button, and `old()` restoration.
- **Quick Price Setup on Product Detail (`/admin/products/{id}/edit`):** added `PriceListDirectory::listCurrentItemsForUnits()` in `PricingService`, guarded route `POST /admin/products/{productId}/quick-price` (`permission:pricing.manage`), ownership check in `ProductController::quickSetPrice()`, and the **"Thiết lập giá bán nhanh"** card in `resources/views/admin/product/form.blade.php` (viewable with `pricing.view`, editable with `pricing.manage`).
- **Tests & Report:** added `tests/Feature/Catalog/AdminProductAndPricingUxTest.php` (4 tests) and exported `docs/improvements/reports/batch-ux1-report.md`.

### Database
- No migrations (maintained at **38** migrations; 0 schema changes).

## Goods Receipt Multi-Item Creation, Detail View & Multi-Photo Confirmation — Batch CG-2 (2026-12-14)

### Added
- **Goods Receipt Confirmation Photos (`Inventory` module):** added `GoodsReceiptImage` model, `GoodsReceipt::images()` relation, `GoodsReceiptItemData`, `GoodsReceiptImageData`, `GoodsReceiptDetailData`, and extended `GoodsReceiptPort` / `GoodsReceiptService` with `findReceiptDetail()` and append-only `attachImages()` (audited via `AuditLogger` action `goods_receipt.images_attached` without ever mutating stock or financial records).
- **Admin Routes & Validation (`GoodsReceiptController`):** added `GET /admin/goods-receipts/{receiptId}` (`admin.goods-receipts.show`, `permission:inventory.view`) and `POST /admin/goods-receipts/{receiptId}/images` (`admin.goods-receipts.images.store`, `permission:inventory.receipt.create`); validated multi-photo uploads (max 10 images/request, max 5MB/image, `jpg,jpeg,png,webp`) stored on `config('filesystems.media_disk', 'public')` under `goods-receipts/{receipt_code}/`.
- **Multi-Item Goods Receipt Creation UX (`resources/views/admin/inventory/receipts/create.blade.php`):** dynamic add/remove rows (min 1 row), per-row searchable product/SKU/variant/unit selector, batch code/MFG/EXP/qty/unit cost inputs, live line total & grand total summary, full `old('items')` restoration, PO prefill compatibility, and multi-photo upload (`images[]`) with live `DataTransfer` thumbnail previews & per-file removal.
- **Rich Goods Receipt Detail & Index (`show.blade.php`, `index.blade.php`):** added staff name, item count, photo count, and detail link to `index.blade.php`; built `show.blade.php` displaying receipt metadata, receiving & posting staff names, timestamps (`display_timezone`), complete received item table, confirmation photo gallery with lightbox modal, and permission-guarded append-photo form.
- **Tests & Report:** added `tests/Feature/Inventory/GoodsReceiptEnhancementTest.php` (2 tests, 55 assertions, verifying 32 SQL Reconciler invariants) and exported `docs/improvements/reports/batch-cg2-report.md`.

### Database
- Migration `2026_12_14_000970_create_goods_receipt_images_table` (total migrations: **38**; additive table `goods_receipt_images` with cascading FK to `goods_receipts.id`, nullable `ON DELETE SET NULL` FK to `admins.id`, and composite index `idx_goods_receipt_images_receipt_sort`). Zero changes to accounting/inventory tables.

## Category Management & Storefront Category Pages — Batch CG-1 (2026-12-13)

### Fixed
- **Admin Category Index HTTP 500:** fixed `$category->sort_order` → `$category->sortOrder` on `CategoryData` in `resources/views/admin/category/index.blade.php` and added thumbnail preview, banner indicator badge, and storefront preview link (`/danh-muc/{slug}`) for active categories.
- **Media Storage Disk Consistency:** updated `CategoryController::store()` and `update()` to store uploaded category thumbnails and banners on `config('filesystems.media_disk', 'public')` instead of hardcoded `'public'`.

### Added
- **Admin Category Media & Description:** extended `Category`, `CategoryData`, `CategoryService`, `StoreCategoryRequest`, `UpdateCategoryRequest`, and `resources/views/admin/category/form.blade.php` to support uploading, replacing, and removing **Thumbnail** (`image`) and **Banner** (`banner`) images (`jpg,jpeg,png,webp`, max 4MB) with live `FileReader` previews, description editing, and reference-safe storage cleanup (`Category::withTrashed()` check before deleting old files).
- **Dedicated Storefront Category Page (`/danh-muc/{slug}`):** added `GET /danh-muc/{slug}` (`categories.show`) → `CatalogController::category()` and `resources/views/storefront/catalog/category.blade.php` rendering category banner (graceful plain header fallback when missing), description (hidden when empty), hierarchical breadcrumbs, active subcategory pills, category-scoped attribute/brand/price/sort filters, pagination, and `<x-storefront.product-card>` with real batched stock, active discounts, and wishlist state across the category and its descendants (`selfAndDescendantIds()`). Returns `404` for inactive or unknown categories.
- **Homepage Category Thumbnails:** updated `resources/views/storefront/home.blade.php` and `resources/css/storefront/app.css` so featured category tiles display crisp `68×68` `object-fit: cover` thumbnails (with icon fallback) and link directly to `route('categories.show', $cat->slug)`.
- **Tests & Report:** added `tests/Feature/Catalog/AdminCategoryTest.php` (3 tests) and `tests/Feature/Storefront/StorefrontCategoryPageTest.php` (3 tests); exported PM review report to `docs/improvements/reports/batch-cg1-report.md`.

### Database
- Migration `2026_12_13_000960_add_banner_path_to_categories_table` (total migrations: **37**; additive nullable `banner_path VARCHAR(255)` after `image_path`).

## Category-Scoped Attributes for Variant Generation & Storefront Filters (2026-12-13)

### Added
- **Category Attribute Scoping (`Product` & `Category` modules):** added `AttributeCatalog::listForCategory()`, `listDirectAttributeIdsForCategory()`, and `syncCategoryAttributes()` in `AttributeService` with ancestor inheritance (child categories inherit from nearest configured parent; unconfigured trees fall back to all attributes for backward compatibility) and `AuditLogger` (`category_attributes.synced`).
- **Admin Category & Product UI:** added **"Thuộc tính áp dụng cho danh mục"** checkboxes + parent-inheritance notice in `resources/views/admin/category/form.blade.php` (`CategoryController`, `StoreCategoryRequest`, `UpdateCategoryRequest`); scoped the variant generator in `ProductController::edit()` & `resources/views/admin/product/form.blade.php` to only display the category's allowed attributes; enforced backend validation in `ProductService::generateVariants()` rejecting disallowed attributes (`variant.attribute_not_allowed_for_category`).
- **Storefront Catalog Filter Scoping:** updated `CatalogController::index()` so filtering by a category (`/san-pham?category_id=...`) shows only that category's relevant attributes in the sidebar filter.
- **Tests & Docs:** added `tests/Feature/Product/CategoryAttributeScopingTest.php` (1 test, 25 assertions) and updated `docs/data-dictionary.md` and `docs/database-erd.md`.

### Database
- Migration `2026_12_13_000950_create_category_attributes_table` (total migrations: **36**; composite PK `(category_id, attribute_id)`, cascading FKs to `categories.id` and `attributes.id`).

## Stock Conversion — Batch SC-3 (Final): Alternative-Unit Shortage Alerts, POS Quick Conversion & Operational Docs (2026-12-13)

### Added
- **Alternative-Unit Availability & Shortage Alerts (`Inventory` & `Sales` modules):** added `AlternativeUnitAvailabilityData`, `StockQuery::alternativeUnitsAvailability(int $variantUnitId)`, and batched `StockQuery::sellableUnitsByVariants(array $variantIds)` in `InventoryQueryService`. Enhanced `StockAllocationService` (`inventory.insufficient_stock`) and `SaleQuoteService` (`sales.insufficient_stock`) to clearly report sellable stock held in alternative packaging units of the same variant (e.g., `"Không đủ tồn kho khả dụng cho đơn vị Chai (cần 10, còn 0). Cùng sản phẩm ở đơn vị khác: 2 Thùng 24."`) plus structured `alternative_units` context — while maintaining **0% automatic/silent conversion**.
- **POS Quick Conversion Shortcut (`POS` module):** added `permission:inventory.convert`-guarded routes `GET /pos/stock-conversions/options` and `POST /pos/stock-conversions` in `app/Modules/POS/Routes/pos.php` (`PosController`), batched `hasConvertibleStock` detection in `PosCatalogService`, and a pre-filled FEFO conversion modal (`"Chuyển đổi đơn vị ngay"`) in `resources/views/pos/index.blade.php` that executes explicit conversion via `StockConversionPort`, immediately refreshes POS stock, and remains completely hidden (with `403` endpoint enforcement) for cashiers lacking `inventory.convert`.
- **Tests, Operational Docs & Final Report:** added `tests/Feature/POS/BatchSC3PosQuickConversionAndAlertsTest.php` (3 tests, 51 assertions), updated `docs/stock-workflows.md`, `docs/admin-guide.md`, and `docs/pos-guide.md`, and exported the final consolidated report to `docs/improvements/reports/stock-conversion-final-report.md`.

### Fixed
- **Timezone Fixture Stability (`ReportTest`):** aligned `ReportTest::buildScenario()` expiry dates with shop display time (`BusinessTime`) instead of raw UTC `now()` so `test_inventory_reports` produces deterministic `days_left = 10` even when executed between 00:00 and 07:00 `Asia/Ho_Chi_Minh`.

### Database
- No migrations (maintained at **35** migrations; 0 schema changes in Batch SC-3).

## Stock Conversion — Batch SC-2: Core Stock Conversion Engine, Reversal, Admin UI & Concurrency (2026-12-12)

### Added
- **Stock Conversion Core (`Inventory` module):** added `CONVERT_OUT` and `CONVERT_IN` to `InventoryTransactionType`, `StockConversion`/`StockConversionItem` append-only models, `StockConverted` event, DTOs (`StockConversionData`, `StockConversionItemData`, `ConvertibleBatchOptionData`), `StockConversionPort` contract (bound in `InventoryServiceProvider`), and `StockConversionService`.
- **Business, Cost & Reversal Guarantees:** enforces zero silent conversion, same variant & `ACTIVE` non-expired batch, whole-number basis conservation (split & merge), exact cost preservation via `Money::ratio` (sweeping remaining balance cost on full depletion — zero rounding drift), reserved-quantity protection, inactive-source draining vs active-target rule, `idempotency_key` deduplication, and one-time append-only Reversal (`reverses_conversion_id`) blocked after any subsequent target balance movement and restoring exact original quantities & `cost_amount`.
- **Admin UI (`/admin/stock-conversions`, guarded by `permission:inventory.convert`):** activates the `"Chuyển đổi đơn vị"` sidebar menu with list/filter (`index`), FEFO-assisted creation form with live quantity & cost preview (`create` + AJAX `options`), and detail view with reversal action (`show` + `reverse`).
- **Reconciler & Concurrency Tests:** extended `Tests\Feature\Qa\Support\Reconciler` with +2 conversion SQL invariants (**32** total invariants), added `tests/Feature/Inventory/StockConversionTest.php` (3 tests, 57 assertions), and added a multi-process convert-vs-POS-sale race to `ConcurrencyTest` (**8/8 passed**, 0 deadlocks). Exported PM review report to `docs/improvements/reports/batch-sc2-report.md`.

### Fixed
- **Fractional Allocation Unit Cost Precision (`OrderService::recordAllocations`):** replaced integer-rounded `$takeCost->ratio(1, $take)` with `bcdiv((string) $takeCost->amount(), (string) $take, 4)` (and same for `order_items.unit_cost`) so fractional per-unit costs (e.g., `500,000đ / 24 cans = 20,833.3333đ`) preserve 4-decimal display precision and pass `Reconciler`.
- **InnoDB Concurrency Safety (`StockConversionService`):** pre-seeds missing `inventory_stocks` rows via `insertOrIgnore`, avoids `lockForUpdate()` gap locks on empty `uq_stock_conversions_idempotency_key`, avoids locking `inventory_batches` ahead of balances, and uses locking reads in deterministic `(batch_id, unit_id)` order to prevent stale `REPEATABLE READ` MVCC snapshots.

### Database
- Migration `2026_12_13_000940_create_stock_conversions_tables` (total migrations: **35**; creates `stock_conversions` and `stock_conversion_items` with unique constraints, composite FKs `(source_variant_unit_id, product_variant_id)` & `(target_variant_unit_id, product_variant_id)`, and all 5 DB `CHECK` constraints).

## Stock Conversion — Batch SC-1: Multi-Unit Packaging Management on Products (2026-12-12)

### Added
- **Multi-Unit Packaging Backend (`Product` module):** extended `ProductCatalog` / `ProductService` with `updateVariantUnit()`, `listUnitsByVariant()`, `variantUnitHasHistory()`, `listLockedUnitIdsForProduct()`, and `addVariantUnitBarcode()`, plus audit logging (`variant_unit.created`, `variant_unit.updated`, `variant_unit.barcode_added`) and `VariantChanged` events.
- **Business Rule Enforcement (`inventory-lifecycle.md §2`):** locked `conversion_factor` on basis units (`variant_unit.basis_factor_fixed`) and on any unit that has inventory/order/receipt/purchase/conversion history (`variant_unit.factor_locked`), enforced cross-product ownership validation, allowed safe deactivation (`is_active = false`) while preserving history, and prevented disabling the last active unit of a variant (`variant_unit.last_active_unit`).
- **Admin UI & Routes:** added guarded `permission:products.update` routes (`products.variants.units.store`, `products.units.update`, `products.units.barcodes.store`), `StoreVariantUnitRequest`/`UpdateVariantUnitRequest`, and the **"Đơn vị tính & Đóng gói bán hàng"** panel inside `resources/views/admin/product/form.blade.php` for configuring multiple selling units (e.g., `Chai` x1, `Lốc 6` x6, `Thùng 24` x24), SKUs, barcodes, and sales/purchase channels per variant.
- **Tests & Report:** added `tests/Feature/Product/BatchSC1VariantUnitManagementTest.php` (2 tests, 51 assertions), locked implementation plan in `docs/improvements/STOCK_CONVERSION_PLAN.md`, and exported Batch SC-1 PM report to `docs/improvements/reports/batch-sc1-report.md`.

### Database
- No migrations (maintained at **34** migrations; 0 schema changes in Batch SC-1).

## Project Improvement — Batch 5 (Final): Wishlist / Favorite Products & Final Regression/Concurrency Verification (2026-12-12)

### Added
- **Wishlist Backend (`Customer` & `Sales` modules):** added `Wishlist` model, `WishlistContract`, and `WishlistService` supporting DB-persisted favorites for authenticated customers (duplicate-safe, owner-scoped) and session-backed favorites (`wishlist_product_ids`) for guests with automatic deduplicated merge on login/registration (`LoginController`, `RegisterController`) preserving existing customer favorites.
- **Per-request O(1) Wishlist View Composer:** registered in `CustomerServiceProvider` (cached on `$request->attributes`, 0 DB queries for guests and 1 query total per authenticated request) so Header counter and all product cards stay within `QueryCountTest` budgets.
- **Storefront Wishlist UI & Routes:** added `GET /yeu-thich`, `POST /yeu-thich/toggle/{productId}`, and `DELETE /yeu-thich/{productId}`; added Header heart icon + live counter badge, CSRF-protected AJAX heart toggles on `<x-storefront.product-card>` across Homepage, Catalog, Search, Related Products, and Product Detail, sidebar link in `/account`, and `/yeu-thich` page reusing `<x-storefront.product-card>` with current price, active discount, stock availability, add-to-cart, remove action, empty state, and safe lifecycle cards for inactive (`Sản phẩm ngừng kinh doanh`), soft-deleted (`Sản phẩm không còn tồn tại`), out-of-stock (`Hết hàng`), and non-online (`Không bán online`) products.
- **Tests, Docs & Final Report:** added `tests/Feature/Storefront/Batch5WishlistTest.php` (2 comprehensive tests), updated `docs/data-dictionary.md` and `docs/database-erd.md` for all 3 additive improvement tables (`product_relations`, `product_discounts`, `wishlists`), and exported the final PM review report to `docs/improvements/reports/batch-5-report.md` with 8 Desktop/Mobile screenshots under `docs/improvements/reports/batch-5-screenshots/`.

### Fixed
- **InnoDB Concurrency Deadlock (`StockAllocationService`):** separated the read-only `products.min_shelf_life_days` lookup from `selectFefoCandidateBalances()` so `FOR UPDATE` locks only `inventory_batch_balances` and `inventory_batches` (never `products` / `product_variants`). Verified full `ConcurrencyTest` **7/7 passed** (0 deadlocks across 6–12 concurrent clients) and full test suite **285 passed, 0 skipped, 0 failed (3,160 assertions)**.

### Database
- Migration `2026_12_12_000930_create_wishlists_table` (final total migrations: **34**; unique `(customer_id, product_id)`, index `(customer_id, created_at, id)`, `ON DELETE CASCADE` on `customer_id` and `product_id`).

## Project Improvement — Batch 4: Product-Level Discounts & Single-Coupon Combination (2026-12-12)

### Added
- **Product Discount Engine (`Promotion` module):** added `ProductDiscount` model, `ProductDiscountData`/`ResolvedProductDiscount` DTOs, `ProductDiscountResolver`/`ProductDiscountAdmin` contracts, and `ProductDiscountService` supporting `PERCENT` and `FIXED` discounts at product-wide or unit-specific scope, resolved strictly against `PriceResolver` selling prices with unit-specific > product-wide precedence, no stacking, deterministic overlap tie-breaker + `Log::warning`, inactive/soft-deleted filtering, and runtime dynamic capping at `resolvedUnitPrice` (`0 ₫`, never negative).
- **Admin CRUD (`/admin/product-discounts`):** guarded by `permission:promotion.manage`, with form validation, overlap rejection, unit/product mismatch rejection, Admin-time fixed-exceeds-retail guard, AuditLogger records on create/update/toggle/delete, and sidebar menu entry under Bán hàng.
- **Financial & Single-Coupon Integration (`Cart`, `Sales`, `Checkout`):** `SaleQuoteService` preserves exact financial semantics (`line_total = gross_amount - discount_amount`, `net_amount = line_total - order_discount_allocated`, `grand_total = SUM(net_amount) + shipping_fee`) with zero double deduction and immutable order snapshots; `PromotionService` & `CheckoutController` evaluate at most ONE valid coupon on post-product-discount eligible `line_total` and explicitly reject multi-coupon submissions.
- **Consistent Storefront Discount Display & Countdowns:** wired original strikethrough price, discounted price, discount badges (`-X%` / `-X.000 ₫`), visual-only JS countdowns (strictly when `ends_at` is set; stops & hides on expiry), and separated Gross / Product Discounts / Coupon / Shipping / Grand Total summaries across Homepage, Catalog, Search, Related Products, Product Detail, Mini Cart, Cart, and Checkout.
- **Tests & Report:** `tests/Feature/Storefront/Batch4ProductDiscountsAndCouponTest.php` (2 comprehensive tests, 86 assertions) and consolidated PM review report in `docs/improvements/reports/batch-4-report.md`.

### Database
- Migration `2026_12_12_000920_create_product_discounts_table` (total migrations: **33**; adds `uq_product_variants_id_product_id` and `product_discounts` with composite FKs `(product_variant_id, product_id)` and `(product_variant_unit_id, product_variant_id)` `ON DELETE RESTRICT`, check constraints, and lookup indexes). Zero changes to `orders` / `order_items`.

## Project Improvement — Batch 3: Multi-Image Products, Product Detail Polish & Directional Related Products (2026-12-12)

### Added
- **Multi-Image Product Management (Phase E):** extended `ProductCatalog` / `ProductService` with `setPrimaryImage()`, `reorderImages()`, `replaceImage()`, and transactional primary-uniqueness & auto-promotion on delete; added reference-safe file cleanup (`deleteMediaIfUnreferenced()`) before removing files from `media_disk`; added guarded Admin routes (`images.store`, `images.primary`, `images.reorder`, `images.replace`, `images.destroy`) and multi-image gallery manager with live `FileReader` preview in `resources/views/admin/product/form.blade.php`.
- **Storefront Product Detail Polish (`images/` File 5):** clickable multi-image thumbnail switcher (hidden for single-image products), tinted specifications/attributes panel (`#F2F6F6`), 4 service commitment tiles, and description/specs tabs in `resources/views/storefront/catalog/show.blade.php`.
- **Directional Related Products (Phase H):** added `ProductRelation` model, `RelatedProductLinkData` DTO, directional CRUD (`listRelatedProductsAdmin`, `listActiveRelatedProducts`, `addRelatedProduct`, `removeRelatedProduct`, `reorderRelatedProducts`, `syncRelatedProducts`) enforcing no self-references and no duplicates at both service and DB levels, Admin management panel on product edit, and storefront horizontal slider/carousel reusing `<x-storefront.product-card>` (excluding inactive/soft-deleted products while preserving DB history, and hiding the entire section when 0 active related products exist).
- **Tests & Report:** `tests/Feature/Storefront/Batch3ProductImagesAndRelatedProductsTest.php` (2 comprehensive tests, 93 assertions) and consolidated PM review report in `docs/improvements/reports/batch-3-report.md` with screenshots in `docs/improvements/reports/batch-3-screenshots/`.

### Database
- Migration `2026_12_12_000910_create_product_relations_table` (total migrations: **32**; unique `(product_id, related_product_id)`, `CHECK (product_id <> related_product_id)`, cascading FKs to `products.id`). `product_images` reused with zero schema changes.

## Project Improvement — Batch 2: Header Mini Cart, Cart Page Polish & Unit-Isolated Stock Availability (2026-12-12)

### Added
- **Unit-isolated sellable stock queries (Phase G):** `StockQuery::sellableAvailability(int $variantUnitId)` and batched `StockQuery::sellableAvailabilityMany(array $variantUnitIds)` in `InventoryQueryService`, querying strictly exact `product_variant_unit_id` rows in `inventory_batch_balances` (default warehouse) with zero automatic unit conversion. Excludes `BLOCKED`, `EXPIRED`, `DEPLETED`, reserved stock, expired batches, and batches violating `products.min_shelf_life_days`.
- **FEFO & online checkout alignment:** `StockAllocationService::selectFefoCandidateBalances()`, `CartService`, and online `SaleQuoteService` enforce the same `min_shelf_life_days` and sellable batch eligibility rules.
- **Storefront stock availability badges:** wired real `Còn hàng` / `Hết hàng` badges (gated by `product.status = ACTIVE`, `variant.status = ACTIVE`, `unit.is_active = true`, `unit.is_sellable_online = true`, and `sellableAvailability > 0`) via batched queries on Homepage, Product Listing, and Product Detail (dynamically per selling unit), hiding/blocking add-to-cart for unavailable units.
- **Header Mini Cart Drawer (Phase C):** right slide-in drawer (`460px` desktop, full-width mobile) matching `images/` File 6, backed by existing `CartServiceContract` / `carts` / `cart_items`, with `GET /gio-hang/mini` and CSRF-protected AJAX add/update/remove handlers for guests and authenticated customers, live VND subtotal synced to header, free-shipping progress notice, empty state, and safe handling of unavailable/deactivated items.
- **Shopping Cart page polish (`/gio-hang`):** updated to match `images/` File 2 with free-shipping progress banner (`shipping.free_threshold`), `64×64` product thumbnails, `− 1 +` quantity stepper, unavailable item notices/badges, and 73/27 totals split layout.
- **Tests & Report:** `tests/Feature/Storefront/Batch2MiniCartAndStockAvailabilityTest.php` (4 tests, 68 assertions) and consolidated PM review report in `docs/improvements/reports/batch-2-report.md` with screenshots under `docs/improvements/reports/batch-2-screenshots/`.

### Database
- No migrations (maintained at 31 migrations; 0 schema changes in Batch 2).

## Project Improvement — Batch 1: Homepage Slider, Banners & Storefront UI Foundation (2026-12-12)

### Added
- **Reusable product card (`<x-storefront.product-card>`):** square `1:1` image area, circular quick-add `+` button, 2-line title clamp, condensed price, and optional props (`discount`, `isInStock`, `showStockBadge`, `isWishlisted`, `showWishlist`) ready for incremental wiring in Batches 2–5 without faking data in Batch 1. Adopted on Homepage (`/`) and Product Listing (`/san-pham`).
- **Single top image-only Homepage Slider:** full-width aspect-ratio carousel (`data-hero-slider`, `data-autoslide-ms="10000"`) with clickable `<a><img></a>` slides (no text/CTA overlays; `title` used as internal Admin label / `alt` only), prev/next buttons, pagination dots, and pause-on-hover/focus in `resources/js/storefront/app.js`.
- **Homepage Service Strip & Banner layout:** 4-column Service Highlights strip below the hero slider, 3-column `HOME_TILE` promotional banner row, featured category strip, and `HOME_WIDE` full-width banner.
- **Header/Nav polish:** right-side `"Ưu đãi hôm nay SALE"` pill in `resources/views/components/layouts/storefront.blade.php`.
- **Admin slider form polish:** clarified `title` as internal label / `alt` text, hid unused text-overlay inputs for sliders, and added live `FileReader` image preview before save in `resources/views/admin/slider/_fields.blade.php`.
- **Idempotent demo banner seeder (`BannerDemoSeeder`):** registered in `CatalogDemoSeeder` ONLY (separate from production `DatabaseSeeder`); generates verified local GD JPEG images on `media_disk` only when absent and seeds `HOME_TILE`/`HOME_WIDE` banners only when `banners` is empty so Admin edits are never overwritten.
- **Tests & Visual Verification:** `tests/Feature/Storefront/Batch1HomepageSliderBannerTest.php` (4 tests, 54 assertions) and Desktop (1920px) / Mobile (390px) screenshots in `docs/ui-validation/batch1/`.

### Database
- No migrations (0 schema changes in Batch 1).

## Phase 12 — Final QA, Security, Performance & Deployment (2026-12-11)

### Fixed
- **Financial/inventory:** cancelling a POS credit sale now clears the debt; repayment retry with the same key no longer reduces debt twice; document-number sequence deadlock (`INSERT … ON DUPLICATE KEY UPDATE`); long idempotency keys hashed; COGS per allocation on duplicate product lines; lock-ordering deadlocks between cancel/ship/sell; duplicate submits return the winner's result instead of a raw 1062.
- **Security:** order tracking needs code and phone, generic not-found, throttled and locked out; POS stored XSS; `SecurityHeaders` middleware; throttles on login, register, reset, checkout, POS search, exports; account-enumeration messages; session cookie `Secure` default in production; `laravel/framework` 12.75.0 → 12.77.0.
- **Performance:** storefront home 14,539 → ~90 queries; catalog SQL paging; paginated admin products; batched promotion mapping; capped POS searches; `idx_orders_ordered_at` (order list 24 ms → 1 ms); lazy images.
- **UI:** horizontal overflow on catalog, cart, checkout, account, dashboard; header cart badge shows the real quantity (`CartServiceContract::itemCount`).

### Added
- Tests: `tests/Feature/Qa` (reconciliation + 7 multi-process races), `Security`, `E2E` (21), `Performance`; helpers in `tests/Support`; `database/perf` measurement scripts.
- Documentation: `qa-financial-inventory.md`, `security-audit.md`, `performance.md`, `ui-validation.md` (+ screenshots), `database-validation.md`, `deployment.md`, `environment-configuration.md`, `backup-and-recovery.md`, `testing-guide.md`, `user-guide.md`, `admin-guide.md`, `pos-guide.md`; `README.md` rewritten.

### Database
- Migration `2026_12_12_000900_add_performance_indexes` (index on `orders.ordered_at`).

### Known, not fixed
See "Phase 12 remaining risks" in `PROJECT_PROGRESS.md`.

## Phase 11 — External Integrations & Notifications (2026-12-11)

### Added
- **Notification module:** `notification_logs` (type, channel, recipient, related order, status, response, error, retry count, unique dedupe key), email channel (9 Vietnamese templates, configurable recipients), Zalo ZNS channel behind a provider interface (template ids from settings, token refresh, `SKIPPED` when unconfigured), queued jobs with back-off, admin log with resend, daily stock alert digest.
- **MoMo and ZaloPay:** real HTTP implementations with signed requests, provider-specific callback verification and responses, status query, expiry; gateways hidden until configured.
- **Settlement:** `GatewayCallbackService` is the only place a gateway payment changes state (callbacks, queries, expiry); duplicate and late-callback protection, amount check against our own record.
- **Bank transfer:** configuration in settings, transfer reference `prefix + order code`, `bank_transactions` history, CSV import, match suggestions, confirm/reject with `payment.confirm_transfer`; payment only after confirmation.
- **Scheduler and queue:** `routes/console.php` schedule, `after_commit` for the database queue, failed-job pruning.
- **Documentation:** `email-integration.md`, `zalo-integration.md`, `momo-integration.md`, `zalopay-integration.md`, `bank-transfer.md`, `queue-and-scheduler.md`.

### Removed
- `SignatureVerifier` and `HmacSignatureVerifier` (generic stubs replaced by provider-specific schemes).

### Database
- Created: `bank_transactions`, `notification_logs`. Settings added for `bank.*` and `notification.*`. Permissions added: `payment.confirm_transfer`, `notification.view`, `notification.manage`.

## Phase 10 — Admin Management, Dashboard & Reporting (2026-12-10)

### Added
- **Navigation:** admin menu regrouped (dashboard/POS, sales, goods, stock and purchasing, finance, content and system), filtered by permission.
- **Customers:** search by name, phone, email, code, saved and order delivery addresses; group/status filters; statistics, total purchased, payment history, debt history.
- **Orders:** All/Online/POS/Cancelled tabs, filters (code, customer, source, status, payment status, date range), cancellation details.
- **Pricing admin:** default price list per group, validity periods in shop time, price history per unit. Fix: re-pricing within one second.
- **Settings:** admin page with validation and audit (`setting.manage`).
- **Promotions:** percent/fixed, order/product/category scope, customer groups, minimum order, period, usage limits, stacking rules, usage recording and revert on cancellation.
- **Content:** slider and banner CRUD with validated uploads and scheduling; featured categories and products.
- **Report module:** dashboard, 10 financial and 6 inventory reports, streamed CSV export with permission checks, audit and formula-injection protection.
- **Documentation:** `admin-management.md`, `dashboard.md`, `reporting.md`, `promotion-management.md`.
- **Tests:** 145 total, including `AdminRouteGuardTest` (every admin/POS route needs the admin guard and a permission).

### Database
- Created: `promotion_targets`, `promotion_customer_groups`, `promotion_usages`, `banners`. Extended `promotions` and `products` (`featured_sort_order`).
- Permissions added: `promotion.manage`, `report.export`, `report.financial`, `slider.manage`, `setting.manage`.

## Phase 9 — Customer E-Commerce Website (2026-12-09)

### Added
- **Storefront modules:** `Slider` (`SliderService`), `Promotion` (`PromotionService`), `Cart` (`CartService` with persistent guest & customer carts and automatic merge on login), and `CustomerAddressService` (`CustomerAddressBook`).
- **Storefront Catalog & Pages:** `HomeController` (DB sliders, featured categories, promotions, featured & latest products), `CatalogController` (server-side filtering by keyword/category/brand/price/attributes, sorting, pagination, SEO meta & canonical URLs), `CartController`, `CheckoutController` (shared `SaleCheckout`, COD, Bank Transfer, MoMo, ZaloPay, authorized Credit), `OrderTrackingController`, and `PageController`.
- **Customer Account:** Extended `AccountController` with address book CRUD, order history, order detail, payment history, and `PENDING` order cancellation.
- **Documentation:** `docs/frontend-implementation.md`, `docs/checkout-workflow.md`, `docs/seo.md`.
- **Tests:** `CustomerEcommerceTest` (70 tests, 454 assertions total).

### Database
- Created: `carts`, `cart_items`, `customer_addresses`, `sliders`, `promotions`.
- Seeded: `StorefrontSeeder` (default sliders and `CHAO2026` promotion).

## Phase 8 — POS System Implementation (2026-12-09)

### Added
- **POS module (`POS`):** `PosCatalogService` (name/SKU/barcode/category search with stock & customer pricing), `PosCustomerService` (customer search + group/price-list/debt), `PosCartService` (server-recalculated cart via `SaleCheckout::quote()`), `PosCheckoutService` (cash, bank transfer, MoMo, ZaloPay, credit, split/partial payments via shared `SaleCheckout::placePosOrder()`), and `PosOrderHistoryService`.
- **POS Terminal & History UI:** Fast AJAX terminal (`/pos`), POS order list & detail (`/pos/orders`), browser-printable `@media print` receipt (`/pos/orders/{id}/receipt`), and authorized POS order cancellation restoring inventory (`POST /pos/orders/{id}/cancel`).
- **Order state machine:** Allowed authorized cancellation of `COMPLETED` `POS` orders in `OrderStateMachine`.
- **Permissions:** Added `pos.discount` to `RolePermissionSeeder` (assigned to `MANAGER` and `SUPER_ADMIN`).
- **Documentation:** `docs/pos-management.md`.
- **Tests:** `PosSystemTest` (68 tests, 415 assertions total).

## Phase 7 — Sales, Order, Payment & Credit Core (2026-12-08)

### Added
- **Shared Sales module (`Sales`):** `SaleQuoteService`, `PlaceOnlineOrderAction`, `PlacePosOrderAction`, `OrderWorkflowCoordinator`, `SalesCoordinator` (`SaleCheckout`), enforcing authoritative server-side pricing and stock reservation/issue for both ONLINE and POS.
- **Order module (`Order`):** Unified `orders`, `order_items`, `order_item_allocations`, `order_status_histories` with full customer/group/price-list/address/product/cost snapshots, 4 independent status dimensions, `OrderStateMachine`, and admin UI (`/admin/orders`).
- **Payment module (`Payment`):** Provider-independent `PaymentService`, `GatewayCallbackService`, `HmacSignatureVerifier`, `MomoGateway`, `ZaloPayGateway`, IPN webhook (`POST /webhooks/payments/{gateway}/ipn`), partial/mixed payments, `Refund` obligations & payouts, and admin UI (`/admin/payments`).
- **Credit module (`Credit`):** Immutable credit ledger (`CreditService` / `CreditLedger`) with `DEBIT`, `CREDIT`, `ADJUSTMENT`, `REVERSAL`, `WRITE_OFF`, `customer_credit_accounts`, `customer_debts`, `credit_allocations`, no credit limit blocking, and admin UI (`/admin/credit`).
- **Customer module:** Added `CustomerAccountService::setCreditEnabled()` with walk-in guard and audit logging.
- **Documentation:** `docs/sales-architecture.md`, `docs/order-management.md`, `docs/payment-management.md`, `docs/order-state-machine.md`, `docs/financial-workflows.md`, updated `docs/credit-management.md`.
- **Tests:** `SalesOrderPaymentCreditTest` (65 tests, 375 assertions total).

### Database
- Created: `orders`, `order_items`, `order_item_allocations`, `order_status_histories`, `payment_methods`, `payments`, `payment_gateway_transactions`, `payment_gateway_callbacks`, `refunds`, `customer_credit_accounts`, `customer_debts`, `credit_transactions`, `credit_allocations`.
- Seeded: `PaymentMethodSeeder` (`CASH`, `COD`, `BANK_TRANSFER`, `MOMO`, `ZALOPAY`, `CREDIT`); updated `RolePermissionSeeder` with order, payment, and credit permissions.

## Phase 6 — Inventory & Supplier Management (2026-12-08)

### Added
- **Single Default Warehouse:** `WarehouseService` (`WarehouseDirectory`) resolving the single seeded active warehouse (`MAIN`); no multi-warehouse UI.
- **Supplier & Purchase Order module:** `Supplier`, `PurchaseOrder`, `PurchaseOrderItem` with CRUD, status workflow (`DRAFT`, `ORDERED`, `PARTIALLY_RECEIVED`, `RECEIVED`, `CANCELLED`), and admin UI (`/admin/suppliers`, `/admin/purchase-orders`).
- **Inventory & Goods Receipt module:** `GoodsReceiptService` (`GoodsReceiptPort`) creating `inventory_batches`, `inventory_batch_balances`, `inventory_stocks`, `inventory_transactions`, and `product_cost_histories` on receipt posting, updating PO received quantities and statuses.
- **FEFO Allocation & Reservations:** `StockAllocationService` (`StockAllocator`) with `SELECT ... FOR UPDATE` row locking, earliest valid expiry priority, expired-batch rejection, configurable/explicit fallback to batches without expiration dates, non-negative stock enforcement, and idempotent reservation/release/commit (`inventory_reservations` using `reference_type`/`reference_id` for future order integration).
- **Stock Adjustments & Alerts:** `StockAdjustmentService` (`StockAdjustmentPort`) with draft -> confirm (`post`) workflow, reserved-stock protection, `AuditLogger` trail, and `InventoryQueryService` (`StockQuery`) for overview, batch balances, transaction ledger, low-stock alerts, and expiry alerts (`/admin/inventory/*`, `/admin/goods-receipts/*`, `/admin/stock-adjustments`).
- **Documentation:** `docs/inventory-management.md`, `docs/fefo-rules.md`, `docs/purchase-management.md`, `docs/stock-workflows.md`.
- **Tests:** `InventoryAndSupplierTest` (61 tests, 319 assertions total).

### Database
- Created: `suppliers`, `purchase_orders`, `purchase_order_items`, `inventory_batches`, `inventory_batch_balances`, `inventory_stocks`, `inventory_transactions`, `goods_receipts`, `goods_receipt_items`, `inventory_reservations`, `stock_adjustments`, `stock_adjustment_items`, `product_cost_histories`.
- Seeded: updated `RolePermissionSeeder` with `inventory.receipt.post`, `inventory.adjust.create`, `inventory.adjust.post`, `purchase.manage`.

## Phase 5 — Product Catalog & Pricing (2026-12-07)

### Added
- **Category module:** hierarchical tree (`depth`, materialised `path`), parent/child cycle guard, image upload, unique slug, featured status & sort order, SEO fields, admin CRUD (`/admin/categories`).
- **Brand module:** brand CRUD (`/admin/brands`), unique slug, logo upload, active/sort order.
- **Product module:** `Product`, `ProductVariant`, `ProductVariantUnit`, `ProductBarcode`, `ProductImage`, `Unit`, `Attribute`, `AttributeValue`, `ProductAttribute`, `ProductAttributeValue`, `ProductVariantAttributeValue`. Every product automatically gets at least one sellable variant (default variant for simple products); supports dynamic attributes, Cartesian variant generation, unique SKUs and barcodes, admin CRUD & filters (`/admin/products`, `/admin/attributes`).
- **Pricing module & CustomerGroup CRUD:** `PriceListItem`, `PricingService` (`PriceResolver`, `PriceListDirectory`) as single source of truth supporting arbitrary customer groups, quantity tiers, effective periods, monotonic tier validation, overlap prevention, append-only price history, and strict missing-price/expired-list behavior without silently falling back to another group. Added `CustomerGroupController` (`/admin/customer-groups`) and `PriceListController` (`/admin/price-lists`).
- **Storefront catalog foundation:** `StorefrontCatalogService` (`StorefrontCatalogQuery`) in `Sales` composing `ProductCatalog` and `PriceResolver`.
- **Shared helper:** `BusinessTime::fromDisplay()` for parsing display-timezone inputs into UTC.
- **Documentation:** `docs/product-management.md`, `docs/product-variants.md`, `docs/pricing-rules.md`, `docs/pricing-service.md`.
- **Tests:** `ProductCatalogTest`, `PricingServiceTest` (57 tests, 277 assertions total).

### Database
- Created: `categories`, `brands`, `units`, `attributes`, `attribute_values`, `products`, `product_attributes`, `product_attribute_values`, `product_variants`, `product_variant_attribute_values`, `product_variant_units`, `product_barcodes`, `product_images`, `price_list_items`.
- Seeded: `UnitSeeder` (`CAI`, `CHAI`, `LON`, `GOI`, `HOP`, `LOC`, `THUNG24`, `KG`); updated `RolePermissionSeeder` with `category.manage`, `brand.manage`, `pricing.manage`.

## Phase 4 — Authentication & Authorization (2026-12-07)

### Added
- **Guards & brokers** (`config/auth.php`, `bootstrap/app.php`): separate `customer` and `admin` session guards and password reset brokers; area-aware guest/user redirects; `active.account` (`EnsureActiveAccount`) and `permission` (`EnsureAdminPermission`) middleware.
- **Shared contract:** `App\Shared\Contracts\AuthorizableAdmin` so `Role` evaluates super-admin authority without violating module boundaries.
- **Role module:** `Role`, `Permission`, `RolePermissionService` (cached per-admin permissions with automatic invalidation), `RolePolicy`, `RoleController`, `RoleServiceProvider`, admin routes and views (`/admin/roles`).
- **Admin module:** `Admin` (name, email, phone, password, avatar, status, last login), `AdminStatus`, `AdminManagementService` (manager CRUD, activation/deactivation, role assignment, own profile & password change, super-admin protection), `AdminPolicy`, `DashboardController`, `ManagerController`, `ProfileController`, admin routes and views (`/admin`, `/admin/admins`, `/admin/profile`).
- **Customer module:** `Customer`, `CustomerStatus`, `CustomerGroupHistory`, `CustomerService` (registration defaulting to `RETAIL`, profile/password updates, admin-only group change with mandatory reason and audit trail), `CustomerPolicy`, storefront `AccountController` (`/account`), admin `CustomerController` (`/admin/customers`).
- **Auth module:** `AuthLoginLog`, `AuthGuard`, `CustomerAuthService`, `AdminAuthService` (login by email or phone, rate limiting 5/60s, session regeneration, active-status check, password reset), storefront & admin auth controllers and views.
- **Documentation:** `docs/authentication.md`, `docs/authorization.md`, `docs/roles-and-permissions.md`.
- **Tests:** `CustomerAuthenticationTest`, `AdminAuthenticationTest`, `AuthorizationAndCustomerGroupTest` (50 tests, 234 assertions total).

### Database
- Created: `admins`, `roles`, `permissions`, `role_permissions`, `admin_roles`, `admin_password_reset_tokens`, `customer_password_reset_tokens`, `auth_login_logs`, `customers`, `customer_group_histories`.
- Connected foreign keys on `settings.updated_by_admin_id` and `price_lists.created_by_admin_id` to `admins.id`.
- Seeded: `RolePermissionSeeder` (5 system roles + permission catalogue), `AdminSeeder` (initial super admin `admin@taphoa.local`), `CustomerSeeder` (system walk-in customer `WALKIN`).

## Phase 3 — Laravel Project Foundation (2026-12-05)

### Added
- Laravel 12.75 application in the project root (PHP 8.2.12), with `.env.example`, `.gitignore` and an initialised git repository (nothing committed).
- **Module foundation:** 21 module directories under `app/Modules`; `config/modules.php`; `ModulesServiceProvider`, which registers a module's provider when it exists and mounts its `Routes/{storefront,admin,pos,webhook}.php` files.
- **Shared kernel** (`app/Shared`): `Money` (integer đồng, half-up rounding, proportional share, exact allocation, VND formatting), `BusinessTime` (UTC storage, shop-time display and business dates), `TextFolder` (Vietnamese accent folding), `BusinessException`, `ApiResponse` (JSON envelope), `AssignRequestId` middleware, `SequenceGenerator` (document codes), `AuditLogger`, `HealthController`; Blade directives `@money`, `@datetime`, `@date`.
- **Setting module:** `SettingReader` contract, cached database implementation with typed and encrypted values, store profile shared with both layouts.
- **Models:** `Setting`, `Warehouse`, `PriceList`, `CustomerGroup`.
- **Configuration:** `config/shop.php` (display time zone, currency, formats), `config/navigation.php` (admin and storefront menus), dedicated `payments` and `inventory` log channels, UTC database session.
- **Frontend:** Vite with two bundles (storefront, admin); jQuery; storefront stylesheet implementing the design system from the screenshots; Tabler-based admin theme; self-hosted Be Vietnam Pro and Barlow Condensed fonts and Tabler Icons.
- **Views:** `<x-layouts.storefront>`, `<x-layouts.admin>`; 10 storefront and 11 admin components (breadcrumb/page header, alert, flash, button, input, select, textarea, checkbox, table, modal, card); placeholder home page; component preview pages; 404 and 500 pages.
- **Routes:** `/`, `/health`, `/up`, and `/ui-kit/storefront`, `/ui-kit/admin` (local and testing only).
- **Quality:** Laravel Pint, Larastan level 6 (`phpstan.neon`), PHPUnit suites Unit, Feature and Architecture (39 tests), Composer scripts `format`, `format:check`, `analyse`, `test`, `check`, `dev`, `setup`.
- **Language:** Vietnamese framework translations (`lang/vi`), locale `vi`.
- **Documentation:** `README.md`, `docs/installation.md`.

### Database
- Created: `settings`, `audit_logs`, `idempotency_keys`, `document_sequences`, `warehouses`, `price_lists`, `customer_groups`; framework tables `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`.
- Constraints as designed: single base price list and single registration-default group through generated columns; price list period check; restricting foreign key from customer groups to price lists.
- Seeded: default warehouse `MAIN`; price lists `RETAIL` (base) and `WHOLESALE`; customer groups `RETAIL` and `WHOLESALE`; 14 initial settings.
- Not created: the default Laravel `users` and `password_reset_tokens` tables (account tables come with authentication).

### Changed
- **Timestamps are stored in UTC** and displayed in `Asia/Ho_Chi_Minh` (Phase 3 instruction). This replaces the local-time storage proposed in Phase 2; `architecture.md` (technology table, ADR-10) and `database-design.md` §3 were updated. Business dates remain stored `DATE` columns, computed in the shop time zone.
- `architecture.md`: module mechanism described as implemented (one registrar instead of a mandatory provider per module); shared kernel folders listed as built.
- `architecture-diagrams/07-deployment.md`: time zone requirement.
- `PROJECT_PROGRESS.md`: Phase 2 marked approved; Phase 3 recorded.

### Removed from the Laravel skeleton
- `User` model, factory and migration; welcome page; Tailwind and axios; Laravel Sail and Pail (not used on this stack).

### Environment
- Development database is XAMPP's MariaDB 10.4.32 (databases `taphoa`, `taphoa_test`). MySQL 8 remains the target.

## Phase 2 correction — Product units, multi-unit inventory and unit conversion (2026-11-28)

Documentation only. No application code, no migrations, no database changes.

### Why
The first Phase 2 design converted all stock into one base unit per variant. The business requires packaging units that are stocked, received, sold and counted independently, with explicit conversion between them, and whole-number quantities.

### Schema changes (79 → 82 business tables)
- **Added** `inventory_batch_balances` — stock per batch and unit: on hand, reserved, total cost.
- **Added** `stock_conversions`, `stock_conversion_items` — immutable conversion documents with both units, quantities, factors, cost moved, batch, user, reason, idempotency key and reversal link.
- **Changed** `inventory_batches` — no longer holds quantities or unit cost.
- **Changed** `inventory_stocks` — one row per variant and unit (was per variant).
- **Changed** `inventory_transactions` — records unit, balance, factor at the time, basis quantity change and cost change; new types `CONVERT_OUT`, `CONVERT_IN`.
- **Changed** `inventory_reservations`, `order_item_allocations` — in the unit of the order line, linked to the unit balance; allocations record cost taken and cost returned.
- **Changed** `product_variant_units` — integer factor, `is_basis` reconciliation flag (replaces `is_base`), optional SKU, reference purchase cost, floor price.
- **Changed** `units` — symbol added.
- **Changed** `goods_receipt_items`, `purchase_order_items`, `stock_adjustment_items`, `product_cost_histories` — per unit, whole quantities; receipt cost kept per received unit.
- **Changed** `order_items`, `order_return_items`, `cart_items`, `price_list_items` — whole quantities; `basis_quantity` replaces `base_quantity` and is for reconciliation only.
- **Changed** `daily_product_sales_summaries` — grain is the selling unit.
- **Removed** `products.base_unit_id`, `products.allow_fractional_quantity`, `product_variants.min_sale_price` (moved to the unit); all `DECIMAL(12,3)` quantity columns are now integers.

### Documents updated
- Regenerated: `data-dictionary.md`, `database-indexes.md`, `database-erd.md`.
- Rewritten: `inventory-lifecycle.md` (unit balances, cost rule, conversion, reversal, FEFO per unit, five worked examples).
- Revised: `database-design.md`, `order-lifecycle.md`, `financial-calculations.md`, `architecture.md` (ADR-05 and ADR-06 revised, ADR-15 added), `module-responsibilities.md`, architecture diagrams 01, 03, 04, 06 and README.
- Added: `architecture-diagrams/08-stock-conversion-sequence.md`.
- Brought in line (Phase 1 documents): `business-rules.md` (BR-PV-2, 7–10; BR-IN-2, 5, 7, 9–11; BR-FE-2, 4, 8; BR-CO-2–4; D-09 and D-10 marked decided), `requirements.md` (AD-53, AD-54, AD-76, CW-36, POS-15), `mvp-scope.md`, `business-workflows.md` §5.

### Decisions recorded
- D-09 and D-10 are decided by the project owner (no longer recommendations).
- The system never converts stock silently; a shortage in the requested unit requires an explicit conversion first.

## Phase 2 — Database Design & System Architecture (2026-11-28)

Documentation only. No application code, no migrations, no database changes.

### Added
- `docs/database-design.md` — conventions, deletion strategy, sources of truth, critical structures (pricing, inventory, orders, payments, credit), concurrency rules, seed data, requirement coverage, open questions.
- `docs/data-dictionary.md` — all 79 business tables with every column, type, nullability, default and meaning.
- `docs/database-indexes.md` — primary keys, unique constraints, indexes with their purpose, foreign keys with delete behaviour, check constraints.
- `docs/database-erd.md` — seven Mermaid ERD diagrams.
- `docs/architecture.md` — technology decisions, source structure, layer rules, module boundaries, events, jobs, authorisation, transactions, testing strategy, ADR list.
- `docs/module-responsibilities.md` — responsibilities, owned tables, public contracts, dependencies and events of the 21 modules and the shared kernel.
- `docs/financial-calculations.md` — revenue, COGS, gross profit, collected amount, receivables, refunds, payment status, with a worked example.
- `docs/order-lifecycle.md`, `docs/payment-lifecycle.md`, `docs/inventory-lifecycle.md`, `docs/credit-management.md` — step-by-step lifecycles with the tables written at each step.
- `docs/architecture-diagrams/` — module dependencies, request flow, online order, POS checkout, payment callback, events and jobs, deployment.

### Changed
- `docs/PROJECT_PROGRESS.md` — Phase 1 marked approved; Phase 2 recorded.

### Design decisions recorded
- Phase 1 recommendations for open decisions D-03 to D-13 applied to the schema, pending confirmation.
- Pack units modelled as `product_variant_units`; prices and barcodes attach to the selling unit, stock to the variant.
- Receivables (`customer_debts`) may exist without an order, for opening balances.
- ADR-01 to ADR-14 (see `architecture.md` §17).

## Phase 1 — Business Analysis & Design Analysis (2026-11-28)

Documentation only. No application code, no database changes.

### Added
- `docs/requirements.md` — functional requirements for the customer website, administration and POS, plus non-functional requirements and out-of-scope list.
- `docs/business-rules.md` — business rules for customer groups, pricing, tiers, variants, batches, FEFO, order/payment/inventory/debt statuses, online and POS lifecycles, payments, partial payment, credit ledger, cancellation, revenue, COGS, gross profit, returns; 15 assumptions and 16 open decisions.
- `docs/business-workflows.md` — Mermaid diagrams: system context, customer order, POS, payment, inventory, customer credit, and supporting flows.
- `docs/design-inventory.md` — inventory of the six files in `images/` with dimensions and contents.
- `docs/design-analysis.md` — design system (sampled colours, typography, layout, components), scope mapping, proposals for missing screens.
- `docs/module-analysis.md` — module responsibilities, data ownership, dependency rules, circular-dependency risks, shared services, cross-module operations.
- `docs/mvp-scope.md` — release classification of all features.
- `docs/PROJECT_PROGRESS.md` — progress tracker.
- `docs/CHANGELOG.md` — this file.

### Decisions recorded
- MySQL 8 as database engine; Vietnamese interface; VND (confirmed by the project owner).
- Laravel 12 selected for PHP 8.2.12 (to be applied when the application is initialised).

### Environment findings
- PHP 8.2.12, Composer 2.3.10, MariaDB 10.4.32 (XAMPP), Node 22.14.0, npm 10.9.2, Git 2.37.3.
