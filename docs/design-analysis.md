# Design Analysis

Based on the six screenshots catalogued in [design-inventory.md](design-inventory.md). Colours below were sampled from the image pixels; fonts and spacing are read by eye and must be re-checked when the frontend is built.

## 1. Important finding about the source of the designs

The screenshots are captures of a commercial theme demo ("Supgor" by KLBTheme). Consequences:

1. **We reproduce the look, not the theme.** The storefront will be written from scratch in Blade, CSS and jQuery. The theme's code, logo, name, demo photos and texts must not be copied into the product.
2. **Brand assets are missing.** A store name and logo are needed (decision D-14). Until then a neutral placeholder is used.
3. **No asset files exist.** Icons will come from an open-licence line-icon set of similar style; product and banner images come from the store's own content.
4. **Content mismatch.** The theme is a multi-vendor, English, USD marketplace. The project is a single Vietnamese store selling in VND. Vendor, multi-currency and multi-language elements are removed.

## 2. Design system

### 2.1 Colour

| Token | Value | Use in the design |
|---|---|---|
| `primary` | `#064C50` (dark teal) | Primary buttons, logo, location icon, active tab, progress bars, links in footer |
| `accent` | `#BDEB69` (lime) | Announcement bar, account icon background |
| `danger` / `sale` | `#F43F5E` (rose) | Discount and SALE badges, counters, free-shipping bar, newsletter button |
| `sale-surface` | `#FFF9FA`, border `#F1DCE2` | Free-shipping notice background |
| `price` / `success` | `#15803D` (green) | Current price, "In Stock" |
| `rating` | `#EAB308` | Stars |
| `text` | `#212529` | Headings and body |
| `text-muted` | `#9CA3AF` | Old price, secondary text, placeholders |
| `surface` | `#FFFFFF` | Page |
| `surface-soft` | `#F9FAFB` | Footer background |
| `surface-input` | `#F3F4F6` | Search box |
| `surface-tint` | `#F2F6F6` | Information panels (nutrition block) |
| `border` / `neutral-button` | `#E5E7EB` | Dividers, card borders, secondary buttons |
| `black` | `#000000` | "Apply coupon" button |

### 2.2 Typography

- A geometric/grotesque sans-serif for UI and headings, medium-to-bold weights, tight letter-spacing on large headings.
- A **condensed** sans-serif for prices and the helpline number — a distinctive trait worth keeping.
- Approximate scale at 1920 px: page title 36–40 px; hero headline about 56 px; section title 20–22 px; nav 18 px; body 15–16 px; small/meta 12–13 px; price on detail page about 28 px.
- **Constraint:** the chosen web fonts must fully support Vietnamese diacritics. Candidates will be shortlisted and compared against the screenshots in the frontend phase (for example Inter or Be Vietnam Pro for text, and a condensed family with Vietnamese support for prices). This is a documented deviation risk: the exact theme fonts are unknown.

### 2.3 Layout and spacing

- Fixed centred container, about 1680 px content width at a 1920 px viewport (≈120 px side margins). A fluid container with a max-width is needed for smaller screens.
- Generous white space; sections separated by 1 px light borders rather than background changes.
- Two-column pages use roughly 73 / 27 (cart) and 50 / 50 (product detail).
- Product grids: 5 columns on desktop.

### 2.4 Shape and elevation

- Radii: about 8–10 px for inputs, buttons and cards; full pill for the search box; circles for icon buttons and counters.
- Almost no shadows; cards use 1 px borders. Overlays (modal, drawer) use a dark translucent backdrop.

### 2.5 Components to build as reusable Blade components

| Component | Seen in | Notes |
|---|---|---|
| Announcement bar | all | Text from settings |
| Utility bar | all | Reduced: about, FAQ, order tracking, contact, phone |
| Header (logo, search, account, cart) | all | Location selector, wishlist, compare removed or deferred |
| Primary navigation with dropdown | all | Driven by the category tree |
| Breadcrumb | 2, 4, 5 | |
| Button (primary, secondary, dark, block) | all | |
| Form field (label, input, password toggle, radio, checkbox) | 3, 4 | |
| Product card | 1, 5 | Badge, image, quick add, name, price/old price, stock label |
| Price display | 1, 5 | Current, old, tier hint |
| Badge (discount, stock, sale) | 1, 5 | |
| Quantity stepper | 2, 5 | |
| Section header with tabs / "View all" | 1 | |
| Hero slider | 1 | From Slider module |
| Banner tile / wide banner | 1 | From Slider/Banner module |
| Category tile strip | 1 | |
| Service highlights | 1, 5 | |
| Tabs | 5 | |
| Info panel with progress bars | 5 | Reused for attributes |
| Notice with progress bar | 2, 6 | Free shipping |
| Cart table and totals panel | 2 | |
| Mini-cart drawer | 6 | |
| Modal | 3 | |
| Accordion | 1 | FAQ |
| Newsletter block, footer | all | Newsletter deferred; footer links from settings |

### 2.6 Interaction patterns

- Add to cart is AJAX and opens the mini-cart drawer; header counter and total update live.
- Login opens in a modal; a full login/register page also exists.
- Carousels for product rows and sliders; tabs switch product sets on the homepage without a page reload.

## 3. Mapping of design elements to project scope

| Design element | Decision | Reason |
|---|---|---|
| Language / currency switchers | Remove | Single language (Vietnamese), single currency (VND) |
| "I am a vendor", vendor cards, "Make money with us" footer column | Remove | Single store, not a marketplace |
| Location selector | Remove | One store; delivery area handled at checkout |
| Compare | Remove | Not requested |
| Wishlist, ratings and reviews | Hide until decided (D-15) | Not in requirements |
| Blog link | Remove | Not requested |
| App-store badges | Remove | No mobile app |
| Videos, testimonials | Remove | No requirement; can return as optional content blocks |
| Newsletter | Defer | Not requested; keep the layout slot |
| "Quantity left" bar on cards | Replace with stock state label | Exact stock is not exposed (A-07) |
| Nutrition panel | Keep, generalised | Shows dynamic attributes |
| Hero slider, banner tiles, category strip, product tabs | Keep | Directly match requirements CW-10 to CW-14 |
| Prices `$2.97` | Change to `74.000 ₫` format | VND has no decimals; long numbers need layout checks |
| Payment logos in footer | Replace | Show the store's real methods (cash, transfer, MoMo, ZaloPay) |

Vietnamese text is typically longer than the English demo text, and VND amounts are longer than dollar amounts; product cards, buttons and the cart table need to be checked for wrapping.

## 4. Missing screens and how they will follow the design system

### 4.1 Customer website

| Missing screen | Proposal |
|---|---|
| Product listing / category / search results | Left filter sidebar (category tree, brand checkboxes, price range, attribute filters, in-stock) about 25 % wide, product grid of 4 columns using the existing product card, toolbar with result count and sort select, pagination with the bordered-button style. On mobile the filters become a drawer, reusing the mini-cart drawer pattern. |
| Variant selector on product detail | Option groups placed between the price and the quantity stepper: bordered chips with 8 px radius, selected state with teal border and tinted background, unavailable state greyed with a strike. Price, SKU, image and stock badge update on selection. |
| Quantity-tier price table | Small table in the tinted info-panel style under the price ("Buy from 10: 70.000 ₫"). |
| Checkout | Same two-column layout as the cart: left — delivery method, address, note, payment method cards with radios; right — sticky order summary reusing the "Cart totals" panel and the teal block button. |
| Payment result / order confirmation | Centred narrow column like the register page: status icon, order code, summary, bank-transfer QR when relevant, buttons to order detail and home. |
| Account area (dashboard, profile, addresses, change password) | Left vertical menu (about 25 %) and right content, reusing form fields and bordered cards. |
| Order history and order detail | Table in the cart-table style with status badges; detail page with status timeline, item table, totals panel. |
| Debt overview | Balance card plus ledger table in the cart-table style. |
| Wholesale request | Form in the register-page style inside the account area. |
| Forgotten / reset password | Centred narrow form like the register page. |
| Empty states (cart, search, orders), 404, 500 | Centred icon, short text and primary button. |
| Static pages (about, policies, contact, FAQ) | Single text column with breadcrumb; FAQ reuses the accordion. |
| Mobile and tablet layouts | Derived from the desktop design: collapsing navigation into a drawer, 2-column product grid on phones, stacked cart and checkout, sticky add-to-cart bar on the product page. |

### 4.2 Admin (no designs supplied)

A ready-made Bootstrap 5 admin kit is recommended rather than a custom design. Preliminary recommendation, to be confirmed before implementation as the master instructions require: **Tabler** (MIT licence, Bootstrap 5, plain HTML that fits Blade, works alongside jQuery, well documented, clean tables and forms). AdminLTE 4 and CoreUI are acceptable alternatives. The admin's primary colour will be set to the storefront teal so the two feel related.

### 4.3 POS (no designs supplied)

Own full-screen layout built with the same admin kit components: large search/barcode field always focused, product results on the left, cart and totals on the right, large touch targets, payment dialog with numeric keypad, keyboard shortcuts, print-only receipt stylesheet.

## 5. Deviations and assumptions to carry forward

1. Brand name, logo and imagery differ from the screenshots (legal necessity).
2. Fonts are matched as closely as possible with Vietnamese-capable families.
3. Marketplace, multi-currency, multi-language, compare, blog, app and video elements are removed.
4. Roughly half of the storefront screens have no reference and are designed by extension of the system above.
5. Responsive behaviour is designed by us; no mobile references exist.
