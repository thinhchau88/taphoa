# UI/UX Design Audit — Customer E-Commerce Website (Revised)

_Date: 2026-12-12_
_Scope: Complete recursive inspection of `images/` and review of every existing customer-facing route/page in the application._

---

## 1. Complete Recursive `images/` Inventory

Recursive scan of `images/` confirmed **0 subdirectories** and **6 PNG files**. All 6 files are full-page 1920 px desktop browser screenshots of the reference theme (`Supgor`). There are **no** standalone banner images, slider images, product photos, icons, or logos inside `images/`.

| # | Relative Path & Filename | Dimensions & Size | Asset Type | Corresponding Customer Page / Component | Reference Role |
|---|---|---|---|---|---|
| 1 | `images/screencapture-klbtheme-supgor-2026-03-30-21_57_15.png` | `1920 × 8981 px` (7,802,038 B) | Full-page desktop screenshot | Homepage (`/`): Announcement, Utility bar, Header, Primary nav, Hero slider, Service strip, Best-selling product cards, 3-tile promo banners, Category strip, Wide banner, Footer | **Authoritative design reference** (layout, colors, spacing, typography, component structure; marketplace/USD/multi-vendor content excluded) |
| 2 | `images/screencapture-klbtheme-supgor-cart-2026-03-30-22_01_12.png` | `1920 × 1991 px` (419,874 B) | Full-page desktop screenshot | Shopping Cart (`/gio-hang`): Breadcrumb, free-shipping progress notice, cart table with thumbnail & stepper, coupon input, Clear All, 73/27 totals panel | **Authoritative design reference** |
| 3 | `images/screencapture-klbtheme-supgor-cart-2026-04-05-15_33_17.png` | `1920 × 2021 px` (858,409 B) | Full-page desktop screenshot | Login modal overlay over cart | **Authoritative design reference** (login form style & overlay backdrop) |
| 4 | `images/screencapture-klbtheme-supgor-my-account-2026-04-05-15_33_56.png` | `1920 × 2422 px` (423,939 B) | Full-page desktop screenshot | Login / Registration (`/login`, `/register`) | **Authoritative design reference** (narrow centered form, password toggle, teal CTA; vendor radio excluded) |
| 5 | `images/screencapture-klbtheme-supgor-product-ritz-fresh-stacks-original-crackers-travel-snacks-11-8-oz-8-multi-snack-packs-2026-03-30-22_00_07.png` | `1920 × 3978 px` (1,629,797 B) | Full-page desktop screenshot | Product Detail (`/san-pham/{slug}`): Gallery + thumbnails, discount badge, price/old price, In Stock badge, stepper + Add to cart, wishlist link, attributes/nutrition tint panel, 4 service tiles, tabs, Related products row | **Authoritative design reference** |
| 6 | `images/screencapture-klbtheme-supgor-product-ritz-fresh-stacks-original-crackers-travel-snacks-11-8-oz-8-multi-snack-packs-2026-03-30-22_00_44.png` | `1920 × 3978 px` (1,652,910 B) | Full-page desktop screenshot | Header Mini Cart Drawer (right slide-in drawer over product page) | **Authoritative design reference** |

**Missing Standalone Assets Confirmed:** `images/` contains **no** standalone slider images, banner art, category icons, or product photos. Standalone demo/production slider and banner images must be uploaded via Admin (or stored explicitly in `storage/app/public/` without referencing nonexistent paths).

---

## 2. Complete Customer-Facing Page Audit

Every existing customer-facing route (verified via `php artisan route:list`) is audited below, distinguishing **Screenshot-Verified** decisions from **Inferred Design System** decisions.

| Page / Route | Design Basis | Current Status | Discrepancies vs Reference / Design System | Required Changes | Priority |
|---|---|---|---|---|---|
| **Global Header & Nav** (`storefront.blade.php`) | **Screenshot-verified** (Files 1–6) | Partial | Missing Wishlist heart icon + counter badge; cart summary displays `N sản phẩm` instead of VND subtotal; cart icon navigates away instead of opening Mini Cart drawer; primary nav has 4 flat links without category dropdown or right-side SALE/Khuyến mãi pill. | Add Wishlist icon+badge, live VND cart total, Mini Cart drawer trigger, category dropdown + SALE pill in primary nav. | **High** |
| **Global Footer** (`storefront.blade.php`) | **Screenshot-verified** (Files 1–6) | Implemented (single-store scope) | Clean 4-column Vietnamese footer; marketplace columns & app badges intentionally excluded. | Retain consistent spacing, borders, and `#F9FAFB` surface. | **Low** |
| **Homepage** (`/`, `home`) | **Screenshot-verified** (File 1) | Partial | Hero renders teal box with text/CTA overlays instead of a single top **image-only** carousel (10s autoslide, internal links); missing 4-item service strip; product cards lack standardized 5-col grid, discount badge, wishlist button, stock label, quick-add `+`, old/new price & countdown; `HOME_TILE`/`HOME_WIDE` banners have no seeded data. | Replace hero with single top image-only slider (10s autoslide, pause on hover/interaction); add 4-item service strip; adopt reusable `<x-storefront.product-card>` in 5-col desktop grid; support `HOME_TILE` & `HOME_WIDE` banners safely. | **High** |
| **Product Listing** (`/san-pham`, `products.index`) | **Inferred from Design System** (cards from Files 1 & 5; 2-col split from File 2) | Partial | Uses inline card markup; missing consistent square image container, discount badge, wishlist toggle, stock badge, quick-add. | Reuse `<x-storefront.product-card>` in 4-col grid beside 25% filter sidebar; keep all URL filter params & responsive mobile collapse. | **High** |
| **Product Detail** (`/san-pham/{slug}`, `products.show`) | **Screenshot-verified** (File 5) | Partial | Single image only (no clickable thumbnail gallery); no discount badge/old price/countdown; no `Còn hàng`/`Hết hàng` pill badge per unit; plain number input instead of `− 1 +` stepper; no wishlist toggle; no tinted attributes panel or 4 service tiles; Related Products is a static category grid rather than Admin-configured horizontal slider. | Implement multi-image gallery switcher, discount badge + countdown, per-unit stock badge, `− 1 +` stepper + AJAX add-to-cart, wishlist button, tinted attributes panel, 4 service tiles, description tab, and horizontal Related Products slider (hidden when empty). | **High** |
| **Header Mini Cart** (Global drawer + `/gio-hang/mini`) | **Screenshot-verified** (File 6) | **Missing** | Does not exist; cart icon links directly to `/gio-hang`. | Implement right slide-in drawer (`~460px` desktop, full-width mobile) backed by `CartService`, AJAX add/update/remove, free-shipping progress, thumbnails, unit, qty, prices, discounts, subtotal, View Cart & Checkout CTAs. | **High** |
| **Shopping Cart** (`/gio-hang`, `cart.index`) | **Screenshot-verified** (File 2) | Partial | Missing free-shipping progress notice (`#FFF9FA`/`#F1DCE2`), missing product thumbnail column, missing `− 1 +` stepper, missing discounted/original unit price display. | Add free-shipping progress bar (when `shipping.free_threshold` set), 64×64 thumbnails, `− 1 +` stepper, discounted price display, clean 73/27 layout. | **High** |
| **Checkout** (`/thanh-toan`, `checkout.index`) | **Inferred from Design System** (2-col totals style from File 2) | Implemented | Summary does not yet show product-level discounts separately from single coupon discount. | Update order summary to display original subtotal, product-level discounts, single coupon discount, shipping fee, and final total; keep existing payment/address flows intact. | **High** |
| **Login** (`/login`, `login`) | **Screenshot-verified** (Files 3 & 4) | Implemented | Full page implemented; lacks password visibility eye toggle. | Add optional password eye toggle; keep existing CSRF, rate-limit, and cart/wishlist merge on login. | **Low** |
| **Registration** (`/register`, `register`) | **Screenshot-verified** (File 4) | Implemented | Full page implemented with Vietnamese single-store fields (name, phone, email, password). | Add optional password eye toggle; keep existing validation & RETAIL group default. | **Low** |
| **Forgot / Reset Password** (`/forgot-password`, `/reset-password/{token}`) | **Inferred from Design System** (narrow centered form from File 4) | Implemented | Consistent with storefront form components. | No structural change required. | **Low** |
| **Customer Profile & Address Management** (`/account`, `/account/password`, `/account/addresses`) | **Inferred from Design System** (`.layout-split--aside`, `.panel`, `.form-cols`) | Implemented | Responsive split layout fixed in Phase 12; consistent with storefront tokens. | Add Wishlist link in account sidebar; keep customer group strictly read-only. | **Low** |
| **Order History & Order Detail** (`/account/orders`, `/account/orders/{orderId}`) | **Inferred from Design System** (`.panel`, `<x-storefront.table>`) | Implemented | Shows independent order & payment statuses, items, payments, and PENDING cancellation. | Ensure order detail clearly reflects product-level line discount and coupon discount snapshots. | **Low** |
| **Order Tracking** (`/tra-cuu-don-hang`, `orders.track`) | **Inferred from Design System** (`.panel`, `.form-cols--track`) | Implemented | Hardened in Phase 12 (requires code + phone, throttled, generic miss). | No visual redesign; preserve security hardening. | **Low** |
| **Wishlist** (`/yeu-thich` — **new**) | **Inferred from Design System** (heart icon from Files 1–6 + `<x-storefront.product-card>`) | **Missing** | Does not exist yet. | Create `/yeu-thich` reusing `<x-storefront.product-card>`, showing current price/discount/stock, remove action, add-to-cart, empty state, and graceful handling of deactivated/unavailable products. | **Medium** |
| **Promotions & Info Pages** (`/khuyen-mai`, `/gioi-thieu`, `/lien-he`, `/cau-hoi-thuong-gap`, `/chinh-sach-giao-hang`, `/chinh-sach-doi-tra`) | **Inferred from Design System** (`.panel`, typography tokens) | Implemented | Consistent with storefront tokens. | No redesign required. | **Low** |

---

## 3. Shared Design System Tokens (Preserved)

- **Container:** `max-width: 1680px`, `24px` gutter, responsive breakpoints (`900px`, `600px`).
- **Colors:** `--color-primary: #064C50`, `--color-accent: #BDEB69`, `--color-danger: #F43F5E`, `--color-danger-surface: #FFF9FA`, `--color-danger-border: #F1DCE2`, `--color-success: #15803D`, `--color-text: #212529`, `--color-text-muted: #6B7280`, `--color-surface-soft: #F9FAFB`, `--color-surface-tint: #F2F6F6`, `--color-border: #E5E7EB`.
- **Fonts:** `Be Vietnam Pro` (UI/headings), `Barlow Condensed` (prices).
- **No frontend frameworks:** Laravel Blade, HTML, CSS, jQuery, JavaScript, AJAX only.

---

## 4. FINAL PM/BA DECISIONS & IMPLEMENTATION READINESS

- **Confirmed Visual References:** All 6 PNGs under `images/` (0 subdirectories) verified with exact dimensions; all 16 customer-facing route groups mapped (distinguishing screenshot-verified vs design-system-inferred layouts).
- **Approved Architecture:** Single reusable `<x-storefront.product-card>` introduced in Batch 1 with optional props (no faked discount/stock/wishlist data prior to Batches 2, 4, 5); single top image-only homepage slider (10s autoslide, internal relative URLs, no text/CTA overlays); banners (`HOME_TILE`, `HOME_WIDE`) seeded only in demo seeder with verified local files.
- **Readiness Gate:** Zero application code or migrations modified. Ready to start **Batch 1** (Homepage single image-only slider, Admin slider preview/validation, repeatable demo banners, Header/Nav/Service strip, and reusable `<x-storefront.product-card>` shell) upon explicit PM/BA approval.
