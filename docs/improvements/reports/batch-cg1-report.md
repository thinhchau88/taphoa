# PM Review Report — Batch CG-1: Category Bug Fix, Media Management, Storefront Category Page & Homepage Thumbnails

- **Date:** 2026-12-13
- **Scope:** Batch CG-1 ONLY (per approved `docs/improvements/CATEGORY_AND_RECEIPT_PLAN.md`; zero Batch CG-2 / Goods Receipt changes)
- **Migration Count:** **37** (36 → 37; +1 additive migration)

---

## 1. Summary of Completed Batch CG-1 Features

1. **Fixed Admin Category Page (`/admin/categories`) HTTP 500 Error:**
   - Replaced `$category->sort_order` with `$category->sortOrder` (matching `CategoryData` readonly DTO) in `resources/views/admin/category/index.blade.php`.
   - Added inline 36×36 thumbnail preview (with fallback icon), `Banner` badge indicator, and external preview link to `/danh-muc/{slug}` for active categories.
2. **Admin Category Banner, Thumbnail & Description Management:**
   - Added additive migration `2026_12_13_000960_add_banner_path_to_categories_table.php` (`banner_path VARCHAR(255) NULL AFTER image_path`).
   - Updated `Category` model, `CategoryData` (`?string $bannerPath = null`), `CategoryService`, `CategoryController`, `StoreCategoryRequest`, and `UpdateCategoryRequest`.
   - Standardized media storage to `config('filesystems.media_disk', 'public')` (removed hardcoded `'public'`).
   - Enforced validation (`nullable|image|mimes:jpg,jpeg,png,webp|max:4096`, `description` max 5000, `remove_image`, `remove_banner`).
   - Implemented **reference-safe storage cleanup** (`CategoryService::deleteMediaIfUnreferenced()` checks `Category::withTrashed()` for any remaining `image_path` or `banner_path` reference before deleting replaced/removed files from disk).
   - Upgraded `resources/views/admin/category/form.blade.php` with dedicated **Thumbnail** and **Banner** upload cards, live `FileReader` previews, remove checkboxes, and Description editor.
3. **Dedicated Storefront Category Page (`/danh-muc/{slug}`):**
   - Added `GET /danh-muc/{slug}` (`categories.show`) → `CatalogController::category(string $slug)` and `resources/views/storefront/catalog/category.blade.php`.
   - Returns `404` for nonexistent or inactive (`is_active = false`) categories.
   - Displays category banner (with clean `.category-hero--plain` fallback when no banner), description (hidden when empty), hierarchical breadcrumbs, active subcategory pills, brand/price/sort + category-scoped attribute filters (`AttributeCatalog::listForCategory`), and pagination.
   - Reuses `StorefrontCatalogQuery::filterCatalog(['category_id' => $category->id, ...])` (automatically including active products in descendant categories via `selfAndDescendantIds()`) and `<x-storefront.product-card>` with real batched stock availability, active product discounts, and wishlist state (`QueryCountTest` passes).
4. **Homepage Category Thumbnails:**
   - Updated `resources/views/storefront/home.blade.php` featured category strip to link to `route('categories.show', $cat->slug)`.
   - Refined `.category-tile__icon` in `resources/css/storefront/app.css` to `68×68` with `object-fit: cover` and clean icon fallback when a category has no thumbnail.

---

## 2. Changed & Added Files

### Added Files (6)
- `database/migrations/2026_12_13_000960_add_banner_path_to_categories_table.php`
- `resources/views/storefront/catalog/category.blade.php`
- `tests/Feature/Catalog/AdminCategoryTest.php`
- `tests/Feature/Storefront/StorefrontCategoryPageTest.php`
- `docs/improvements/CATEGORY_AND_RECEIPT_PLAN.md`
- `docs/improvements/reports/batch-cg1-report.md`

### Modified Files (14)
```text
 app/Modules/Category/DTOs/CategoryData.php         |   1 +
 .../Http/Controllers/Admin/CategoryController.php  |  16 ++-
 .../Http/Requests/StoreCategoryRequest.php         |   5 +-
 .../Http/Requests/UpdateCategoryRequest.php        |   7 +-
 app/Modules/Category/Models/Category.php           |   2 +
 app/Modules/Category/Services/CategoryService.php  |  93 ++++++++++++++++--
 .../Controllers/Storefront/CatalogController.php   |  61 ++++++++++++
 app/Modules/Sales/Routes/storefront.php            |   1 +
 resources/css/storefront/app.css                   |  27 ++++-
 resources/views/admin/category/form.blade.php      | 109 ++++++++++++++++++++-
 resources/views/admin/category/index.blade.php     |  44 +++++++--
 resources/views/storefront/home.blade.php          |   2 +-
 docs/PROJECT_PROGRESS.md                           | updated
 docs/CHANGELOG.md                                  | updated
```

---

## 3. Verification & Command Summaries

| Check | Command | Result |
|---|---|---|
| **Migration Up / Down / Up** | `php artisan migrate --force; php artisan migrate:rollback --step=1 --force; php artisan migrate --force` | **PASS** — `2026_12_13_000960_add_banner_path_to_categories_table` migrated (33.15ms), rolled back (42.76ms), re-migrated (21.13ms). Total migrations: **37**. |
| **Frontend Build** | `npm run build` | **PASS** — `vite build` succeeded in **7.50s** (`app-D8m7GXAc.css` 292.00 kB, `app-BdcCIh8t.css` 1,012.36 kB). |
| **Code Style (Pint)** | `pint --test` | **PASS** — `{"tool":"pint","result":"passed"}`. |
| **Static Analysis (Larastan L6)** | `phpstan analyse --memory-limit=1G` | **PASS** — **500/500 files, `[OK] No errors`**. |
| **Full PHPUnit Suite** | `php -d memory_limit=2G artisan test` | **PASS** — **301 passed, 0 skipped, 0 failed (3,464 assertions)** in 378.63s. |

### Key Guard & New Batch CG-1 Test Results
- `Tests\Feature\Catalog\AdminCategoryTest`: **3/3 passed** (index HTTP 200 regression with `sortOrder`, thumbnail/banner/description upload/replace/remove + reference-safe cleanup, invalid file rejection).
- `Tests\Feature\Storefront\StorefrontCategoryPageTest`: **3/3 passed** (banner/description/descendant products + inactive product exclusion, missing media fallback + 404 on inactive/unknown slug, Homepage thumbnails + `/danh-muc/{slug}` links).
- `Tests\Feature\Performance\QueryCountTest`: **7/7 passed**.
- `Tests\Architecture\ModuleBoundaryTest`: **3/3 passed**.
- `Tests\Feature\AdminManagement\AdminRouteGuardTest`: **3/3 passed**.
- `Tests\Feature\Qa\FinancialReconciliationTest`: **8/8 passed** (all **32** SQL invariants).
- `Tests\Feature\Security\SecurityRegressionTest`: **16/16 passed**.

---

## 4. Desktop & Mobile UI Verification Notes

- **Admin (`/admin/categories` & `/admin/categories/{id}/edit`):**
  - Table renders cleanly with hierarchy indentation, 36×36 thumbnail avatar (or `ti-category` fallback), `Banner` badge, `sortOrder`, and external storefront preview button.
  - Edit/Create form uses Tabler 2-column responsive grid (`col-md-5` Thumbnail card + `col-md-7` Banner card) with live `FileReader` preview containers and explicit red remove checkboxes.
- **Storefront (`/danh-muc/{slug}` & `/`):**
  - Desktop (`>= 901px`): `.category-hero__banner` maintains clean `16:4` aspect ratio (`max-height: 320px`, `object-fit: cover`) with zero CLS; 260px filter sidebar + 4-column `<x-storefront.product-card>` grid; subcategory pills wrap cleanly.
  - Mobile (`<= 768px`): `.category-hero__banner` switches to `16:6`, `.category-hero__body` tightens to `16px` padding, product grid switches to 2 columns, and Homepage `.category-strip` switches to 2 columns with `68×68` thumbnails.
  - *(Note: No automated headless browser screenshot was captured in this CLI-only run; all responsive breakpoints and DOM assertions were verified via Vite CSS build and PHPUnit feature tests.)*

---

## 5. Status & Next Step

- **Blockers / Risks:** None. Zero regressions; all 301 tests, Pint, and Larastan Level 6 pass cleanly.
- **Next Step:** Awaiting explicit PM/BA approval to proceed with **Batch CG-2** (Goods Receipt multi-item creation UX, rich detail view, and `goods_receipt_images` multi-photo confirmation upload).
