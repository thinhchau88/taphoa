# Frontend Implementation (Phase 9)

Customer storefront implemented with Laravel Blade, HTML, CSS (`resources/css/storefront/app.css`), and vanilla JS/AJAX (no frontend frameworks).

## 1. Design Tokens & Layout
- Uses `<x-layouts.storefront>` (`resources/views/components/layouts/storefront.blade.php`) matching the Phase 1 design system (`#064c50` primary, `#bdeb69` accent, `Be Vietnam Pro` + `Barlow Condensed`, Tabler icons).
- Responsive header, search bar, primary navigation, mobile menu toggle, footer, accessible forms, empty states, and flash alerts.

## 2. Storefront Pages
- **Homepage (`GET /` — `HomeController`):** Database-backed `sliders`, featured `categories`, active `promotions`, featured `products`, and latest `products`.
- **Product Catalog (`GET /san-pham` — `CatalogController@index`):** Server-side filtering by keyword (`q`), `category_id`, `brand_id`, `price_min`, `price_max`, `attrs[]` (attribute values), `sort` (`newest`, `featured`, `price_asc`, `price_desc`), and pagination with all filter query parameters preserved in the URL.
- **Product Detail (`GET /san-pham/{slug}` — `CatalogController@show`):** Product info, images, variants & selling units, SKU, brand, description, customer-specific price via `PricingService` (never exposing wholesale prices to guests or retail customers), live stock availability (`StockQuery`), and related products.
- **Persistent Cart (`GET /gio-hang` — `CartController` + `CartService`):** Database-persisted `carts` & `cart_items` for both guests (via `cart_token` session key) and authenticated customers, with stock validation, server-side price recalculation, and automatic guest-to-customer cart merge on login (`LoginController`).
- **Customer Account (`GET /account` — `AccountController`):** Profile update, address book CRUD (`customer_addresses`), read-only customer group display, order history, order detail with payment history, and cancellation for `PENDING` orders.
- **Order Tracking (`GET /tra-cuu-don-hang` — `OrderTrackingController`):** Lookup by order code and optional phone showing independent `status`, `paymentStatus`, timeline (`statusHistories`), and delivery details.
