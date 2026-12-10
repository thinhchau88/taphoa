# Design Inventory

Inspected on 2026-11-28. Every file under `images/` was opened and viewed; dimensions were read from the files.

## 1. Summary

- `images/` contains **6 PNG files, all full-page browser screenshots** (1920 px wide) of the commercial WordPress/WooCommerce theme **"Supgor" by KLBTheme**, captured from its public demo.
- They cover **customer website pages only**: home, product detail (two states), cart (two states), my-account.
- There are **no** admin designs, **no** POS designs, **no** checkout or product-listing designs.
- There are **no separate asset files**: no logo, icons, fonts, banners, product photos or source design files (Figma/PSD). Everything visible exists only inside the screenshots.
- No mobile or tablet screenshots; responsive behaviour is not documented by the designs.

| Requested design type | Available? | Source |
|---|---|---|
| Customer website | Partly | 6 screenshots |
| Homepage | Yes | file 1 |
| Product listing / search | **No** | product cards visible on home and related products |
| Product detail | Yes | files 5, 6 |
| Shopping cart | Yes | files 2 (page), 6 (drawer) |
| Checkout | **No** | — |
| Login | Yes (modal) | file 3 |
| Registration | Yes (page) | file 4 |
| Customer account area | **No** | only the logged-out login/register view |
| Admin dashboard | **No** | — |
| POS | **No** | — |
| Icons, logo, fonts, banners | **No files** | visible in screenshots only |

## 2. File-by-file inventory

### File 1 — Homepage
- **Path:** `images/screencapture-klbtheme-supgor-2026-03-30-21_57_15.png`
- **Dimensions:** 1920 × 8981 px, PNG, 7.8 MB
- **Page/module:** Customer website — homepage (Slider, Category, Product, Promotion modules)
- **UI elements, top to bottom:**
  1. Announcement bar (lime) with previous/next arrows.
  2. Utility bar: About, FAQ, My account, Order tracking, delivery promise, Contact, language and currency switchers.
  3. Main header: logo, location selector, pill search box, account / wishlist / compare / cart icons with counters and cart total.
  4. Primary navigation with dropdowns and a "Best Seller / SALE" link on the right.
  5. Hero slider: discount callout, large headline, text, "Shop Now" button, price, product photo, slide dots.
  6. Service highlights row (4 items with icons).
  7. "Our Best Selling Products": section title with category tabs; 5-column product carousel; cards show discount badge, image, round add button, rating, name, price and old price, "quantity left" bar.
  8. Scrolling text ticker ("$50 off your first order").
  9. Three promotional banner tiles (grey, yellow, grey) with title, text, button, photo.
  10. "Shop by Categories": 9 image tiles with labels and "View All".
  11. Two vendor/brand cards, each with two products.
  12. Wide banner with headline and button.
  13. "Campaign Snack Products": bundle block ("Buy All Products"), central tall banner, product grid with stock labels.
  14. Newsletter strip (pink).
  15. Testimonial block (cream) with stars.
  16. Four video tiles.
  17. FAQ accordion beside a portrait photo.
  18. App badges and helpline; "Join the club" newsletter; 4-column footer; copyright and payment logos.
- **Related assets (not supplied as files):** logo, hero and banner photos, category images, product photos, line icons, payment logos.
- **Observations:** the richest reference for components. Several blocks are marketplace- or theme-specific (vendors, videos, testimonials, app badges, multi-currency) and have no counterpart in the requirements.

### File 2 — Cart page
- **Path:** `images/screencapture-klbtheme-supgor-cart-2026-03-30-22_01_12.png`
- **Dimensions:** 1920 × 1991 px, PNG, 0.4 MB
- **Page/module:** Customer website — cart (Cart, Promotion modules)
- **UI elements:** breadcrumb; free-shipping progress notice (pink, with progress bar); cart table (thumbnail, name, price, quantity stepper, subtotal, remove); coupon input with black "Apply coupon" button; grey "Clear All" button; "Cart totals" side panel (subtotal, shipping options as radios, shipping destination with "Change address", total, teal "Proceed to checkout" button); shared header and footer.
- **Related assets:** product thumbnail, icons.
- **Observations:** two-column layout, about 73 % / 27 %. This is the closest reference for the missing checkout page.

### File 3 — Login modal (over the cart page)
- **Path:** `images/screencapture-klbtheme-supgor-cart-2026-04-05-15_33_17.png`
- **Dimensions:** 1920 × 2021 px, PNG, 0.9 MB
- **Page/module:** Customer website — login (Auth module)
- **UI elements:** dimmed page overlay; centred modal about 1230 px wide split in two: lifestyle photo on the left, form on the right ("Log in", username or email, password, remember me, grey "Log in" button, "Lost your password?", terms note, footer line "Register Now"); close button.
- **Related assets:** modal photo.
- **Observations:** login is a modal opened from the account icon, not a page. The underlying page is an empty cart, but the empty-cart state itself is hidden by the modal.

### File 4 — My account (login / register tabs)
- **Path:** `images/screencapture-klbtheme-supgor-my-account-2026-04-05-15_33_56.png`
- **Dimensions:** 1920 × 2422 px, PNG, 0.4 MB
- **Page/module:** Customer website — registration (Auth module)
- **UI elements:** breadcrumb; centred narrow form (about 590 px) with "Login | Register" text tabs; intro text; email; password with show/hide icon; "I am a customer / I am a vendor" radios; privacy note; full-width teal "Register" button.
- **Observations:** shows only the logged-out state. The vendor option does not apply. The fields are fewer than the project needs (name and phone are required).

### File 5 — Product detail
- **Path:** `images/screencapture-klbtheme-supgor-product-ritz-fresh-stacks-original-crackers-travel-snacks-11-8-oz-8-multi-snack-packs-2026-03-30-22_00_07.png`
- **Dimensions:** 1920 × 3978 px, PNG, 1.6 MB
- **Page/module:** Customer website — product detail (Product, Pricing, Inventory, Cart modules)
- **UI elements:** breadcrumb with category; gallery (large image with discount badge, three thumbnails); title; rating and SKU; short description; price (green, condensed type) with old price; "In Stock" badge; quantity stepper and wide "Add to cart" button; wishlist and compare links; nutrition panel with progress bars; four feature tiles; category, tags, share icons; tabs (Description, Reviews, More Products); "Related products" row of five cards; shared footer.
- **Observations:** a simple product. **No variant selector is shown**, so the variant picker must be designed. The nutrition panel maps naturally to dynamic product attributes.

### File 6 — Product detail with mini-cart drawer
- **Path:** `images/screencapture-klbtheme-supgor-product-ritz-fresh-stacks-original-crackers-travel-snacks-11-8-oz-8-multi-snack-packs-2026-03-30-22_00_44.png`
- **Dimensions:** 1920 × 3978 px, PNG, 1.7 MB
- **Page/module:** Customer website — mini-cart (Cart module)
- **UI elements:** same page as file 5 with a right-hand drawer about 550 px wide: "Your Cart" title and close button; free-shipping progress; cart line card (thumbnail, name, quantity × price, "Remove"); subtotal; "View cart" (teal) and "Checkout" (grey) buttons; "Recently Removed Products" carousel; overlay on the page.
- **Observations:** confirms the add-to-cart interaction is AJAX with a slide-in drawer.

## 3. Other files in the project

| Path | Type | Note |
|---|---|---|
| `requirements/doc.txt` | Text, 3 KB | Original requirements in Vietnamese. Not a design file. |

No other files or directories exist in the project root. The project is confirmed to be new: no Laravel application, no source code, no database files, no git repository.
