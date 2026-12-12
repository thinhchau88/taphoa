# Project Improvement Audit & Implementation Plan (Final)

_Date: 2026-12-12_
_Status: Final Audit Refinement Complete — **Awaiting Explicit PM/BA Approval for Batch 1** (no application code, migrations, or production data modified)._

---

## 1. Verified Current Baseline (Observed on 2026-12-12)

| Check | Command | Observed Result |
|---|---|---|
| Migrations | `database/migrations/` count | **31 migration files** |
| Code Style | `pint --test` | **Passed** |
| Static Analysis | `phpstan analyse --memory-limit=1G` | **470 / 470 files, `[OK] No errors`** |
| Test Suite | `QA_SKIP_CONCURRENCY=1 composer check` | **264 passed, 7 intentionally skipped (`ConcurrencyTest`), 0 failed, 2,604 assertions** |

Existing tests will never be deleted, weakened, or bypassed.

---

## 2. Existing Database Structure Verification (§3)

Inspected all 31 files under `database/migrations/`:

| Table | Current State | Source Migration | Planned Change |
|---|---|---|---|
| `sliders` | **EXISTS** (`title`, `subtitle`, `image_path`, `link_url`, `button_text`, `sort_order`, `is_active`, `starts_at`, `ends_at`) | `2026_12_09_000600_create_storefront_tables.php` | **No schema change.** Reuse table; `title` acts as internal Admin label / `alt` only; storefront renders image-only slides. |
| `banners` | **EXISTS** (`position`, `title`, `subtitle`, `image_path`, `link_url`, `button_text`, `sort_order`, `is_active`, `starts_at`, `ends_at`) | `2026_12_10_000710_create_banners_table.php` | **No schema change.** Reuse existing `BannerService` & `HOME_TILE`/`HOME_WIDE` positions. |
| `product_images` | **EXISTS** (`product_id`, `product_variant_id`, `path`, `alt_text`, `is_primary`, `sort_order`) | `2026_12_07_000250_create_products_tables.php` | **No schema change.** Extend service/controller/UI for set-primary, reorder, replace, preview, and safe file cleanup. |
| `product_relations` | **DOES NOT EXIST** | — | **New additive table** (Batch 3). |
| `product_discounts` | **DOES NOT EXIST** | — | **New additive table** (Batch 4) + additive unique index `(id, product_id)` on `product_variants` for composite FK integrity. |
| `wishlists` | **DOES NOT EXIST** | — | **New additive table** (Batch 5). |

Zero duplicate tables; zero destructive changes to existing tables.

---

## 3. Order Financial Calculation Semantics (§1)

Verified against `app/Modules/Sales/Services/SaleQuoteService.php` and `tests/Feature/Qa/Support/Reconciler.php` (lines 135–158). **The existing architecture ALREADY implements the exact intended financial model with 100% compatibility:**

### 3.1 Column Definitions (Unchanged Semantics)

| Table.Column | Exact Semantic Meaning |
|---|---|
| `order_items.unit_price` | Resolved original selling price per unit (from `PriceResolver`, **before** product discount and coupon). |
| `order_items.quantity` | Whole-number quantity in the selected `product_variant_unit_id`. |
| *(derived)* `gross_amount` | `unit_price × quantity`. |
| `order_items.discount_amount` | Line-level discount total (`product_discount_per_unit × quantity` on Online; `product_discount + authorized_manual_line_discount` on POS). Never subtracted from `unit_price`. |
| `order_items.line_total` | `gross_amount − discount_amount` (line subtotal after product-level discount). |
| `order_items.order_discount_allocated` | Proportional share of the order-level coupon (or POS order discount) allocated via `Money::allocate()` (largest-remainder integer VND). |
| `order_items.net_amount` | `line_total − order_discount_allocated` (final net merchandise revenue of the line). |
| `orders.items_subtotal` | `Σ(unit_price × quantity)` across all order items. |
| `orders.items_discount_total` | `Σ(order_items.discount_amount)` across all order items. |
| `orders.order_discount_amount` | Total single-coupon discount (or POS manual order discount) = `Σ(order_items.order_discount_allocated)`. |
| `orders.grand_total` | `items_subtotal − items_discount_total − order_discount_amount + shipping_fee` = `Σ(order_items.net_amount) + shipping_fee` (`>= 0`). |

### 3.2 Anti-Double-Deduction & Snapshot Guarantees
- `unit_price` is always the pre-discount resolved selling price; `discount_amount` is deducted **once** to form `line_total`.
- Coupon discount (`order_discount_amount`) is evaluated on eligible `line_total` (post-product-discount) and deducted **once** via `order_discount_allocated` to form `net_amount`.
- **Worked Example:**
  - Product A: `unit_price = 100,000`, `qty = 2` → `gross_amount = 200,000`.
  - Active 5% product discount → `discount_amount = 10,000` (`5,000 × 2`) → `line_total = 190,000`.
  - Product B: `unit_price = 50,000`, `qty = 2` → `gross_amount = 100,000`; no product discount → `discount_amount = 0`, `line_total = 100,000`.
  - Eligible discounted subtotal = `190,000 + 100,000 = 290,000`.
  - Single coupon `CHAO2026` (`-20,000`, min `200,000`) applies: allocated proportionally by weights `[190000, 100000]` via `Money::allocate()` → `13,103` (Line A) + `6,897` (Line B) = `20,000`.
  - `net_amount`: Line A = `176,897`, Line B = `93,103` (`Σ = 270,000`).
  - With `shipping_fee = 15,000`: `grand_total = 270,000 + 15,000 = 285,000`.
  - Check existing Reconciler invariant: `items_subtotal (300,000) − items_discount_total (10,000) − order_discount_amount (20,000) + shipping_fee (15,000) = 285,000` (exact match).
- **Refunds & Cancellations:** Always use immutable `orders` / `order_items` snapshots (`net_amount`, `paid_amount`, `grand_total`) — never re-query current `product_discounts` or `promotions`.

---

## 4. Product Discount Data Integrity & Business Rules (§2)

### 4.1 Schema & Referential Integrity (`product_discounts`)
`product_variant_units` already has `UNIQUE(id, product_variant_id)` (`uq_product_variant_units_id_product_variant_id`), while `product_variants` links to `products(id)`. To guarantee at **both DB level and service level** that `product_variant_unit_id` belongs to the same `product_id`:
1. Add non-destructive unique index `uq_product_variants_id_product_id` on `product_variants(id, product_id)`.
2. `product_discounts` columns:
   - `id`, `product_id` (FK → `products.id` `RESTRICT` on delete), `product_variant_id` (nullable), `product_variant_unit_id` (nullable), `discount_type` (`PERCENT` | `FIXED`), `discount_value` (`DECIMAL(15,2)`), `starts_at` (`DATETIME` nullable), `ends_at` (`DATETIME` nullable), `is_active` (`BOOLEAN` default `true`), `created_by_admin_id` (nullable FK → `admins.id` `SET NULL`), timestamps.
   - **Composite FKs:**
     - `FOREIGN KEY (product_variant_id, product_id) REFERENCES product_variants(id, product_id) ON DELETE RESTRICT`
     - `FOREIGN KEY (product_variant_unit_id, product_variant_id) REFERENCES product_variant_units(id, product_variant_id) ON DELETE RESTRICT`
   - **Check constraints:**
     - `((product_variant_unit_id IS NULL AND product_variant_id IS NULL) OR (product_variant_unit_id IS NOT NULL AND product_variant_id IS NOT NULL))`
     - `discount_value > 0`
     - `(discount_type <> 'PERCENT' OR discount_value <= 100)`
     - `(starts_at IS NULL OR ends_at IS NULL OR ends_at > starts_at)`
   - **Indexes:** `idx_product_discounts_lookup (product_id, is_active, starts_at, ends_at)`, `idx_product_discounts_unit (product_variant_unit_id, is_active, starts_at, ends_at)`.
3. **Service-level validation & Audit:** Validate `unit.productId === productId`, reject overlapping active time windows for the same `(product_id, product_variant_unit_id)` scope, and record every create/update/toggle/delete via `AuditLogger`.
4. **Inactive/Deleted Product or Unit:** Soft-deleted/inactive products or inactive units are ignored by `ProductDiscountResolver` while preserving historical discount rows for audit.
5. **Precedence, Overlap Tie-Breaker & Runtime Validation:**
   - Unit-specific discount overrides product-wide discount; never stack multiple product discounts.
   - If legacy/imported overlap exists, deterministic tie-breaker (`updated_at DESC, id DESC`) + `Log::warning('product_discount.overlap_detected', ...)`.
   - At resolution time against the actual resolved selling price (customer group / price list / unit / quantity tier), cap fixed discount to `resolvedUnitPrice` so final unit price is guaranteed `>= 0`.

---

## 5. Inventory Availability — Independent Selling Units Preserved

- `StockQuery::sellableAvailability(int $variantUnitId)` and `StockQuery::sellableAvailabilityMany(array $variantUnitIds)` query **strictly the exact `product_variant_unit_id`** in `inventory_batch_balances` joined with `inventory_batches` and `products`:
  - `inventory_batches.status = 'ACTIVE'`
  - `inventory_batches.expires_on IS NULL OR inventory_batches.expires_on >= DATE_ADD(shop_today, INTERVAL products.min_shelf_life_days DAY)`
  - Sums `GREATEST(0, on_hand_quantity - reserved_quantity)`.
- **Zero automatic unit conversion:** `CARTON: 1` & `CAN: 0` → `CARTON` = `Còn hàng`, `CAN` = `Hết hàng`. Explicit stock conversion remains staff-only.

---

## 6. Wishlist & Related Products Lifecycle (§4)

| Product State | `wishlists` Behavior | `product_relations` Behavior |
|---|---|---|
| **Inactive** (`status != 'ACTIVE'`) | Row preserved in DB; on `/yeu-thich`, displays "Sản phẩm ngừng kinh doanh" with disabled add-to-cart and active Remove button. | Row preserved for Admin (badged inactive); **excluded** from storefront Related Products carousel (section hidden if 0 active items remain). |
| **Soft-deleted** (`deleted_at IS NOT NULL`) | Row preserved; skipped or shown as unavailable with Remove button on `/yeu-thich` — never crashes or 404s. | Row preserved; **excluded** from storefront queries — never breaks Product Detail. |
| **Permanently deleted** (only if no order/stock history) | `ON DELETE CASCADE` removes orphan wishlist row cleanly. | `ON DELETE CASCADE` on both `product_id` and `related_product_id` removes orphan links cleanly. |
| **Unavailable online** (`is_sellable_online = false` or `sellableAvailability = 0`) | Displayed on `/yeu-thich` with `Hết hàng` / `Không bán online` label and disabled add-to-cart. | Displayed on Related Products slider (if active) with `Hết hàng` label and disabled quick-add. |

---

## 7. Revised 5-Batch Implementation Plan & Dependencies

| Batch | Phases | Dependencies | Complexity |
|---|---|---|---|
| **Batch 1** | Phase B + Phase A (Shell & Card Foundation) | Verified baseline | **Medium** |
| **Batch 2** | Phase C (Mini Cart) + Phase G (Unit-Isolated Stock Availability) | Batch 1 | **Medium** |
| **Batch 3** | Phase E (Multi-Image Products) + Phase H (Directional Related Products) | Batches 1–2 | **Medium** |
| **Batch 4** | Phase D (Product-Level Discounts + 1-Coupon Combination) | Batches 1–2 | **Large** |
| **Batch 5** | Phase F (Wishlist) + Full Regression, Concurrency & Screenshot Verification | Batches 1–4 | **Medium** |

---

## 8. FINAL PM/BA DECISIONS & IMPLEMENTATION READINESS

### 8.1 Confirmed Requirements
- Customer website visual fidelity aligned to the 6 reference screenshots in `images/` (Blade, HTML, CSS, jQuery, JavaScript, AJAX only; no SPA frameworks).
- Single top homepage slider (image-only, no text/CTA overlay, 10s autoslide, relative internal URLs, Admin preview/order/toggle/delete).
- Existing `sliders`, `banners`, `product_images` tables reused without destructive changes; only 3 new additive tables (`product_relations`, `product_discounts`, `wishlists`).
- Reusable `<x-storefront.product-card>` created once in Batch 1 with optional props (never faking discount/stock/wishlist data before their batches).
- Shared `CartService` for Mini Cart and full Cart (server-recalculated, AJAX, CSRF-protected).
- Unit-isolated stock availability (`sellableAvailability` / `sellableAvailabilityMany`), preserving independent selling units and explicit stock conversion.
- Order financial model verified 100% compatible with `SaleQuoteService` and `Reconciler` (`gross = unit_price * qty`, `line_total = gross - discount_amount`, `net_amount = line_total - order_discount_allocated`, `grand_total = SUM(net_amount) + shipping_fee`).
- Directional related products (`product_relations`), DB + guest-session-merged wishlist (`wishlists`), multi-image primary/secondary management with safe storage cleanup.

### 8.2 Decisions Approved in This Review
- Preserve exact existing order/order-item financial column semantics (no silent redefinition; zero double deduction).
- Enforce `product_discounts` cross-table integrity via additive unique index on `product_variants(id, product_id)` + composite FKs + service-level validation + `AuditLogger`.
- Keep all 31 existing migrations and all 264+7 baseline tests intact without weakening or bypassing any test.
- Separate idempotent demo banner/slider seeders from production `DatabaseSeeder` and never reference nonexistent image paths.

### 8.3 Remaining Technical Assumptions
1. **Fixed discount > resolved selling price at runtime:** Proposed default is to **cap** the discount at `resolvedUnitPrice` (yielding `0₫`, never negative) and log a warning (can be switched to "skip discount" if PM prefers).
2. **Standalone slider/banner image assets:** Because `images/` has only full-page screenshots, demo seeders will only reference verified files stored on `media_disk`; production slides/banners will be uploaded by Admin.

### 8.4 Risks Requiring Verification During Implementation
- `QueryCountTest` N+1 budgets on Homepage/Catalog/POS when adding batched stock, product discounts, and wishlist lookups.
- `FinancialReconciliationTest` (all 30 SQL invariants) and `ConcurrencyTest` after integrating product-level discounts + 1-coupon combination in Batch 4.
- `ModuleBoundaryTest` across `Slider`, `Product`, `Inventory`, `Promotion`, `Cart`, `Customer`, and `Sales`.
- Desktop (1920px) and mobile (390px / 820px) overflow & visual comparison against `images/`.

### 8.5 Exact Scope & Acceptance Criteria for Batch 1 (Awaiting Approval)
**Scope (Batch 1 ONLY — no migrations needed):**
1. **Homepage Top Slider (Phase B):**
   - Exactly ONE slider at the top of `/`, rendering **image-only** clickable slides (`<a><img></a>`, no text/CTA overlays; `title` used as `alt` / internal Admin label only).
   - Automatic 10-second (`10000ms`) slide transition, smooth transition, pause on hover/focus, manual prev/next & dot controls, fixed responsive aspect ratio preventing CLS.
   - Internal relative destination URL validation (`^/[a-zA-Z0-9\-_/?=&%#]*$`) in `ContentItemRequest` & `SliderService`.
   - Admin slider form (`/admin/sliders`) with image-first workflow, live upload preview (`FileReader`), display order, active/inactive toggle, optional schedule, edit & delete.
2. **Banners (Phase B):**
   - Render `HOME_TILE` (3-column tiles) and `HOME_WIDE` banner positions cleanly on `/` when active banners exist.
   - Add strictly idempotent demo seeder (in `CatalogDemoSeeder`, separate from production `DatabaseSeeder`, never overwriting Admin-created/edited records, never referencing nonexistent paths).
3. **Header, Nav, Service Strip & Reusable Product Card Shell (Phase A):**
   - Polish storefront Header & Primary Nav (category dropdown, right-side "Khuyến mãi / SALE" pill badge, responsive mobile nav).
   - Add 4-column Service Highlights strip below the hero slider (matching `images/` File 1).
   - Create reusable `<x-storefront.product-card>` component (with optional props for future discount/stock/wishlist — **no faked data in Batch 1**) and adopt it on Homepage & Product Listing (`/san-pham`).
   - Run `npm run build` and `composer check`, plus Batch 1 feature tests (single top slider, multiple image-only slides, 10s autoslide config, relative URL validation, Admin CRUD/preview, repeatable banner seeder, zero regression on existing tests).
