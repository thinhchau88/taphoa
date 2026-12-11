# UI/UX validation (Phase 12 §6)

## Method and limits

- **Browser:** real Google Chrome (headless, `--headless=new`) driven over the DevTools protocol by a throw-away Node script (not committed). No Playwright/Puppeteer was used.
- **Data:** scratch database `taphoa_e2e` (migrated + seeded: StorefrontSeeder, 2 categories, 6 products with stock and retail prices, one registered customer, one online COD order). The `taphoa` dev database was not touched. The app was served with `php artisan serve` on `127.0.0.1:8765` and stopped afterwards.
- **Screens captured** (customer, then admin, logged in through the real forms): home, catalog, empty search result, product detail, empty cart, cart with items, checkout, login, register, order tracking, account, account orders, 404, admin dashboard / orders / products, POS — at **1920, 820 and 390 px**. JPEGs (quality 45) are in [`docs/ui-validation/`](ui-validation/), named `<screen>-<width>.jpg`. The script also measured horizontal overflow (`scrollWidth` vs `clientWidth`) for each screen.
- **Compared against:** the six Supgor PNGs in `images/` (home, cart, cart with login modal, my-account/register, product detail ×2) and [design-analysis.md](design-analysis.md).
- **Limits:** this is a visual review by eye plus an overflow measurement. It is **not** a pixel diff, and there is no cross-browser test (Chrome only; no Safari/Firefox, no real phone). The reference shots are an English multi-vendor USD theme, so only layout, spacing, colour and component style are comparable — content differences are intentional (design-analysis §3). No product photos exist in the demo data, so image rendering with real photos was **not** verified. Admin pages have no reference design. The error 500 page was not captured (no safe way to trigger it); 404 and validation states were.
- Not verified: the mini-cart drawer and the login modal from the references (neither exists in the implementation — see table), keyboard/focus order, screen-reader behaviour, print CSS.

## Fixed during this review (small, safe)

| Area | Symptom (measured) | Fix |
|---|---|---|
| Storefront catalog, 390 px | Filter sidebar and product grid side by side; page 520 px wide, product cards cut off | Two-column pages now use `.layout-split` (collapses to one column below 901 px) — [app.css](../resources/css/storefront/app.css) |
| Storefront cart, 820 and 390 px | Totals panel pushed off screen (page 966 px / 959 px wide) | Same `.layout-split--summary` |
| Storefront checkout, 390 px | Summary column overflowed (594 px) | Same `.layout-split--checkout` |
| Storefront account, 390 px | Sidebar + content overflowed (605 px); address form grids too narrow | `.layout-split--aside`, `.form-cols` collapse below 601 px |
| Order tracking form, narrow | Three-column inline grid | `.form-cols--track` |
| Admin dashboard, 390 px | Date-range inputs and "Xem" button ran off the card (457 px) | `flex-wrap` + `w-auto` on the filter form — [dashboard.blade.php](../resources/views/admin/dashboard.blade.php) |

After the fixes every captured screen reports no horizontal overflow at 1920/820/390. Rebuilding the front-end (`npm run build`) is required for the CSS change; `public/build` is git-ignored.

## Remaining differences from the reference

Severity: **High** = blocks or misleads a user, **Medium** = visibly different from the reference/expected behaviour, **Low** = cosmetic or intentional scope cut.

| Area | Reference | Implementation | Severity |
|---|---|---|---|
| Header cart badge and total (all storefront pages) | Live item count and amount ("$2.97") | Hard-coded placeholder: always `0` and `0 ₫`, even with items in the cart (visible on cart/checkout) — [storefront.blade.php](../resources/views/components/layouts/storefront.blade.php) lines 89 and 92. Not fixed: needs a cart lookup on every request, which is a design/performance decision | **High** |
| Product images | Photo on every card and detail page | No photo → cards show text only with no image area; detail page shows a grey placeholder with the product name (detail is fine, cards are not) | Medium |
| Product card | Image, discount badge, rating, quick-add "+", stock bar | Text-only card with category, price and full-width "Thêm vào giỏ" button; no badge/rating/bar | Medium (ratings and bars are out of scope, design-analysis §3) |
| Product detail | Quantity stepper (− 1 +), thumbnails gallery, tabs, nutrition/attribute panel, service icons, related products | Plain number input beside the price/"Thêm vào giỏ"; no gallery thumbnails with a single image, no tabs, no attribute panel, no service icons; related products present | Medium |
| Add to cart feedback | AJAX, opens mini-cart drawer | Full page POST + redirect; no drawer | Medium |
| Login | Modal over the page plus full page | Full page only, no modal | Low |
| Register page | "Login / Register" tabs, password eye toggle | Separate pages, no show-password toggle | Low |
| Announcement bar | Lime bar with promo text above the header | Absent on all pages (top bar shows only links) | Low |
| Utility bar | About, FAQ, My account, Order tracking, "Order now… within 15 min", language/currency | About, FAQ, Order tracking, Contact (language/currency/"15 min" removed on purpose) | Low |
| Header | Location selector, wishlist, compare icons | Removed on purpose (design-analysis §3) | Low |
| Primary nav | Dropdown menus, Best Seller + SALE badge | Four flat links (Trang chủ, Sản phẩm, Khuyến mãi, Liên hệ); no dropdowns or SALE badge | Medium |
| Hero | Full-width photo slider with discount badge | Teal gradient banner with text and button from the Slider table; no photo (no assets), slider arrows/dots not seen with one slide | Medium |
| Home sections | Service highlights, banner tiles, category strip with images, per-vendor rows, newsletter, testimonials, FAQ accordion, video grid | Featured categories (icon tiles), promotion card, featured and newest product grids only | Low (scope cut) |
| Cart page | Free-shipping progress notice, quantity stepper, thumbnail, coupon box under the table, "Clear All", shipping options in totals | Table with number input + "Cập nhật", no thumbnail, no free-shipping bar; coupon is entered at checkout; summary panel simpler | Medium |
| Cart/checkout tables on phones | n/a (reference shows desktop only) | After the fix the table scrolls horizontally inside its panel on 390 px (the "Cập nhật"/delete columns are off-screen until scrolled) | Medium |
| Checkout | Two-column, payment-method cards | Two-column with radios; only methods that are configured appear (COD only on a fresh install, by design) | Low |
| Footer | App-store badges, helpline number, newsletter, 5 link columns, payment logos | Logo + 3 link columns + one-line payment text; no helpline, newsletter or logos | Low (scope cut) |
| Typography / colour | Teal `#064c50`, lime `#bdeb69`, rose `#f43f5e`, green `#15803d`, condensed digits for price | Matches: teal buttons and headings, lime account button, rose cart badge, green condensed prices (Barlow Condensed + Be Vietnam Pro render Vietnamese diacritics correctly) | — (matches) |
| Empty states | n/a in reference | Present and styled: empty cart, "Không tìm thấy sản phẩm phù hợp", 404 page with CTA, empty POS cart, empty dashboard tables; account-orders empty state not captured (the demo customer has an order) | — (OK) |
| Validation states | Red asterisk labels | Required labels carry a red asterisk; server errors are re-displayed (verified by the E2E tests, not screenshotted) | — |
| Admin (Tabler) | No reference | Dark sidebar, cards, tables, filters, status badges render consistently; sidebar is `position: fixed` so full-page captures show it cut at the viewport height (capture artefact, not a defect). Order list date inputs show the browser's `mm/dd/yyyy` placeholder (browser locale) | Low |
| POS | No reference | Product grid left, customer/cart/payment panels right on desktop; no horizontal overflow at 820 and 390 px (stacking not inspected visually) | — |
| Dashboard chart | No reference | Revenue chart area is blank with no data (legend and axis dates still shown) — an empty-data message would be clearer | Low |

## Reproducing

1. Create an empty DB, `DB_DATABASE=<db> php artisan migrate --seed`, create a few categories/products/prices/receipts (see `tests/Feature/E2E/E2ETestCase.php::makeProduct` for the calls).
2. `npm run build`, then `DB_DATABASE=<db> php artisan serve --port=8765`.
3. Open each URL listed above at 1920/820/390 px in any browser and compare with `images/`.
