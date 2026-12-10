# SEO Implementation (Phase 9)

Search engine optimization across storefront catalog and product pages.

## 1. Friendly URLs
- Product listing: `/san-pham` (with clean query parameters for category, brand, price, attributes, sort, and page).
- Product detail: `/san-pham/{slug}` (unique product slug).
- Promotions & static info pages: `/khuyen-mai`, `/gioi-thieu`, `/lien-he`, `/cau-hoi-thuong-gap`, `/chinh-sach-giao-hang`, `/chinh-sach-doi-tra`, `/tra-cuu-don-hang`.

## 2. Meta Tags & Canonical URLs
- `<x-layouts.storefront>` renders `<title>`, `<meta name="description">`, and `<link rel="canonical">`.
- **Category pages:** Use `categories.meta_title` and `categories.meta_description` when set, falling back to category name/storefront default.
- **Product detail pages:** Use `products.meta_title` and `products.meta_description` when set, falling back to product name and short description, with canonical URL `route('products.show', $product->slug)`.
- Admin & POS routes carry `<meta name="robots" content="noindex, nofollow">`.
