# Product Management

Implemented in Phase 5 (`Category`, `Brand`, and `Product` modules).

## 1. Categories

- Hierarchical tree with `parent_id`, `depth`, and materialised `path` (`/`, `/<parent_id>/...`).
- Supports image upload, unique `slug`, `sort_order`, `is_featured` + `featured_sort_order`, `is_active`, and SEO fields (`meta_title`, `meta_description`).
- Cycle guard prevents assigning self or a descendant as parent; deletion is blocked if children or active products exist.
- Admin routes: `/admin/categories` (`category.view`, `category.manage`).

## 2. Brands

- Full CRUD with unique `slug`, optional logo upload, description, `sort_order`, `is_active`.
- Deletion is blocked if active products reference the brand.
- Admin routes: `/admin/brands` (`brand.view`, `brand.manage`).

## 3. Products

- `products` supports `category_id`, optional `brand_id`, `name`, unique `slug`, accent-folded `search_name`, `short_description`, `description`, `product_type` (`SIMPLE` | `VARIABLE`), `status` (`DRAFT` | `ACTIVE` | `INACTIVE`), `is_featured`, shelf-life rules (`track_expiry`, `min_shelf_life_days`, `near_expiry_warning_days`, `is_returnable`), and SEO metadata.
- Multiple images per product via `product_images` (`is_primary`, `sort_order`, optional `product_variant_id`).
- Admin routes: `/admin/products` (`products.view`, `products.create`, `products.update`) with filtering by keyword (name/SKU/barcode), category (including descendants), brand, and status.

## 4. Storefront Catalog Foundation

- `App\Modules\Sales\Contracts\StorefrontCatalogQuery` (`StorefrontCatalogService`) composes `ProductCatalog` and `PriceResolver` to provide server-side product listing (`listProducts`) and detail (`findProductBySlug`) data for the current customer or guest without coupling `Product` to `Pricing`.
