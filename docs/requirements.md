# Requirements

Grocery E-commerce & POS Management System — Phase 1 business analysis.

Sources: `requirements/doc.txt` (original request), the project master instructions (confirmed business decisions 1–16), the six design screenshots in `images/`, and decisions confirmed on 2026-11-28 (MySQL 8, Vietnamese UI, VND).

Requirement IDs are stable and are referenced from the other documents. Priority (`M` must-have, `L` later, `F` future) is assigned in [mvp-scope.md](mvp-scope.md). Items marked **(A-nn)** depend on an assumption listed in [business-rules.md](business-rules.md#18-assumptions); items marked **(D-nn)** depend on an open decision listed in [business-rules.md](business-rules.md#19-missing-or-ambiguous-business-decisions).

## 1. Business context

- One physical grocery store with one warehouse (the store's own stock room). No multi-branch, no multi-warehouse.
- Two sales channels: the online storefront and the in-store POS. Both write to one shared sales/order core, one stock, one customer base, one debt ledger.
- Two customer groups at launch, `RETAIL` and `WHOLESALE`; the group decides the default price list.
- Goods are perishable or dated: stock is held in batches with expiry dates and issued FEFO (first expired, first out).
- The owner sells on credit ("bán nợ") to known customers and manages that debt manually. There is no credit limit.
- Currency is VND. The interface language is Vietnamese.

## 2. Actors

| Actor | Description |
|---|---|
| Guest | Unauthenticated visitor. Browses, searches, sees retail prices, builds a cart. |
| Customer (retail) | Registered customer in group `RETAIL`. |
| Customer (wholesale) | Registered customer moved to `WHOLESALE` by an admin. Sees wholesale prices. |
| Walk-in customer | Anonymous buyer at the POS. Represented by one system customer record, always retail, never on credit. |
| Super admin | Highest authority. Owns every permission, manages managers and roles. Cannot be deleted or demoted by others. |
| Manager / staff | Back-office user whose abilities come from assigned roles (e.g. sales manager, warehouse keeper, accountant). |
| Cashier | Staff user with POS permissions. |
| External systems | MoMo, ZaloPay, bank transfer (VietQR), Zalo (OA/ZNS), SMTP mail server. |

## 3. Customer website

### 3.1 Registration and authentication
- CW-01 Register with full name, phone number, email and password. Phone is unique and is the primary identifier; email is unique when present. **(D-03)**
- CW-02 Log in with phone or email plus password; "remember me"; log out.
- CW-03 Forgotten-password reset by email link.
- CW-04 New accounts start in group `RETAIL`.
- CW-05 Login throttling and standard session security. Locked/disabled accounts cannot log in.
- CW-06 Customer accounts and admin accounts are separate identities with separate guards and login pages.

### 3.2 Homepage
- CW-10 Hero slider managed from admin: image, title, subtitle, price/discount callout, button and link target (product, category, promotion or URL), display period, order.
- CW-11 Sections of products by *featured category*, chosen and ordered in admin (the "Our Best Selling Products" tabbed block in the design).
- CW-12 Promotional banner tiles managed from admin (three-tile row and wide banner in the design).
- CW-13 "Shop by categories" strip with category images.
- CW-14 Best-selling and on-promotion product blocks.
- CW-15 Announcement bar, service highlights (delivery, returns, payment), FAQ accordion, store contact block — content from settings.

### 3.3 Product catalog, search and filtering
- CW-20 Category listing pages with a category tree (parent/child).
- CW-21 Keyword search over product name, SKU, barcode and brand, with a header search box.
- CW-22 Filters: category, brand, price range, dynamic attributes (e.g. flavour, size, colour), in-stock only, on-promotion.
- CW-23 Sorting: newest, price ascending/descending, best selling.
- CW-24 Pagination; filter state is kept in the URL so results can be shared.
- CW-25 Product cards show image, name, price for the viewer's price list, strike-through reference price when discounted, discount badge, stock state, quick add-to-cart.

### 3.4 Product details
- CW-30 Image gallery, name, SKU, brand, category, short and long description, dynamic attributes/specifications.
- CW-31 Variant selection (e.g. flavour × pack size); price, SKU, image and stock state follow the selected variant.
- CW-32 Price shown is the price resolved for the viewer (group price list, quantity tiers). Quantity-tier table is shown when tiers exist.
- CW-33 Stock state: in stock / low stock / out of stock. Exact quantities are not exposed to customers. **(A-07)**
- CW-34 Quantity stepper and add-to-cart; related products.
- CW-35 Expiry information is not shown per batch; products within the minimum shelf-life rule are simply sellable. **(A-08)**
- CW-36 Unit selection: the customer chooses among the product's available selling units (e.g. can or carton); price and stock state follow the selected unit, and different units are separate cart lines.

### 3.5 Cart
- CW-40 Add, change quantity, remove, clear. AJAX mini-cart drawer and full cart page as in the design.
- CW-41 Guest cart is kept by session/cookie and merged into the customer cart at login.
- CW-42 Cart lines hold only variant and quantity. Prices are always recalculated from Pricing; the cart never stores a trusted price.
- CW-43 Coupon code entry; free-shipping progress notice.
- CW-44 Stock is validated on every change and again at checkout; the cart does not reserve stock.

### 3.6 Checkout
- CW-50 Checkout requires a logged-in customer. **(D-03)**
- CW-51 Delivery method: home delivery or pick-up at store. Delivery address book with province / ward, receiver name and phone. **(D-05)**
- CW-52 Shipping fee calculated from configurable rules (flat fee, free above a threshold). **(D-05)**
- CW-53 Order note; order summary with line prices, discounts, shipping fee, grand total.
- CW-54 Totals are recomputed and stock is re-validated server-side at the moment of placing the order; the customer is told if a price or availability changed.
- CW-55 Placing an order is idempotent (double-click or retry never creates two orders).

### 3.7 Payments (online channel)
- CW-60 Cash on delivery / cash at pick-up.
- CW-61 Bank transfer (VietQR with the order code as transfer content), confirmed by admin. **(D-01)**
- CW-62 MoMo. **(D-01)**
- CW-63 ZaloPay. **(D-01)**
- CW-64 Buy on credit ("nợ"): offered only to customers an admin has enabled for credit. **(D-04)**
- CW-65 Payment result page and order confirmation email.

### 3.8 Customer profile
- CW-70 View and edit personal information; change password.
- CW-71 Address book (multiple addresses, one default).
- CW-72 Show current customer group. A customer may submit a wholesale request with business details; the decision is made by an admin. **(A-01)**
- CW-73 Debt overview: current balance and the ledger of charges and repayments (read-only).

### 3.9 Order history
- CW-80 List of own orders, both online and POS purchases linked to the account, with status and payment status.
- CW-81 Order detail with status timeline, items, prices as sold, payments, delivery data.
- CW-82 Cancel own order while it is still `PENDING`. **(A-10)**
- CW-83 Re-order (copy items to cart at current prices).

### 3.10 Customer groups
- CW-90 Group determines the default price list. Wholesale prices are visible only to logged-in wholesale customers.
- CW-91 Group changes take effect on new carts/orders only; existing orders keep their snapshot.

## 4. Administration

### 4.1 Admin authentication
- AD-01 Separate admin login (email or phone + password), throttled. Password reset.
- AD-02 Own profile: phone, email, password.
- AD-03 Optional: two-factor authentication for admin accounts (later).

### 4.2 Manager management
- AD-10 Create, edit, disable managers/staff; assign roles; reset passwords.
- AD-11 The super admin account is protected (cannot be deleted, disabled or stripped of rights by others).

### 4.3 RBAC
- AD-20 Roles made of granular permissions (`module.action`, e.g. `order.cancel`, `inventory.adjust`, `credit.record_payment`, `pos.discount`).
- AD-21 Seeded roles: Super Admin, Manager, Cashier, Warehouse, Accountant. Roles are editable.
- AD-22 Permissions are enforced server-side by Policies/Gates on every route and action, and menus hide what a user cannot do.

### 4.4 Customer management
- AD-30 List and search by name, phone, email, address, group; filter by debt, status.
- AD-31 Customer detail: profile, addresses, group, price list, order statistics (order count, total spent, last order), debt balance and ledger.
- AD-32 Create customers manually (needed for POS and wholesale customers).
- AD-33 Change customer group; approve or reject wholesale requests; every change is audited with actor, time, old/new value and reason.
- AD-34 Enable/disable credit purchasing per customer; lock/unlock accounts.

### 4.5 Category and brand management
- AD-40 Category tree CRUD with image, slug, order, active flag, "featured on homepage" flag and homepage order.
- AD-41 Brand CRUD with logo, slug, active flag.
- AD-42 Categories/brands in use cannot be hard-deleted; they are deactivated.

### 4.6 Product and variant management
- AD-50 Product CRUD: name, slug, category, brand, descriptions, images, status, unit of measure.
- AD-51 Dynamic attributes: admin defines attributes (flavour, colour, size…) and values; attributes can be variant-defining or descriptive only.
- AD-52 Variants: each sellable variant has its own SKU, barcode(s), images, prices, cost and stock. A product without options has exactly one default variant.
- AD-53 Packaging units per variant (e.g. can, pack, carton): each unit has its own name, symbol, optional SKU, barcode, selling price, purchase cost and stock, an integer conversion factor against the variant's reconciliation basis, and switches for purchasing, online selling and POS selling. Units with history are deactivated, not deleted. (Confirmed in the Phase 2 correction.)
- AD-54 Quantities are whole numbers; fractional quantities are not supported. (Confirmed in the Phase 2 correction; replaces the earlier "sold by weight" item.)
- AD-55 Per-product shelf-life rules: whether expiry tracking is mandatory, minimum remaining days to sell, near-expiry warning days.
- AD-56 Bulk import/export by spreadsheet (later).

### 4.7 Pricing
- AD-60 Price list CRUD (name, code, validity period, active flag). Multiple lists.
- AD-61 Assign a default price list to each customer group.
- AD-62 Maintain variant prices per price list, with optional quantity tiers.
- AD-63 Every price change creates a new history record (who, when, old, new, effective period). Nothing is overwritten.
- AD-64 Cost history per variant, fed by goods receipts.
- AD-65 Price preview tool: "what does customer X pay for variant Y at quantity Z, and why".

### 4.8 Inventory
- AD-70 Stock view per variant and per batch: on hand, reserved, available, expiry date, cost.
- AD-71 Goods receipt creates batches (batch code, manufacture date, expiry date, quantity, unit cost).
- AD-72 Stock adjustment (stock-take difference, damage, expiry write-off) with reason and approval permission.
- AD-73 Movement ledger: every change of stock is an immutable movement row linked to its source document.
- AD-74 Alerts: low stock, near expiry, expired stock.
- AD-75 Stock-take sessions (later).
- AD-76 Stock is tracked per batch **and unit**; receipts can contain several units of the same product. Explicit stock conversion between units of a variant (break a carton into cans, combine cans into a carton) with reason, audit trail, idempotency and reversal by a compensating document. Lists of convertible shortages and FEFO advisories.

### 4.9 Supplier and purchasing
- AD-80 Supplier CRUD (name, contact, tax code, address, notes).
- AD-81 Purchase order → goods receipt (full or partial) → batches and cost history.
- AD-82 Supplier payables tracking. **(D-12)**
- AD-83 Return to supplier (later).

### 4.10 Orders
- AD-90 List and search by order code, date range, customer name or phone, channel, status, payment status.
- AD-91 Order detail with snapshot of items/prices/costs, status timeline, payments, stock allocations, notes.
- AD-92 Status transitions: confirm, prepare, hand over to delivery, mark delivered/completed, cancel (with reason).
- AD-93 Create an order on behalf of a customer (phone order) through the same sales core.
- AD-94 Print order / delivery note.
- AD-95 Returns and refunds against completed orders.

### 4.11 Payments
- AD-100 Payment list and detail; filter by method, status, date, cashier.
- AD-101 Record manual payments (cash, bank transfer) against an order; confirm bank transfers.
- AD-102 Gateway transaction log (MoMo/ZaloPay request, callback, signature check, result).
- AD-103 Refund records. Payments are never deleted; mistakes are corrected by reversal entries.

### 4.12 Credit (customer debt)
- AD-110 Debt list: customers with outstanding balance, ageing (0–30, 31–60, 61–90, >90 days).
- AD-111 Customer ledger: every charge, repayment, refund and adjustment with running balance.
- AD-112 Record a debt repayment (cash/transfer) and allocate it to open orders (oldest first by default, or chosen).
- AD-113 Manual adjustment / write-off with mandatory reason and dedicated permission.
- AD-114 Debt statement print/export per customer.

### 4.13 Promotions
- AD-120 Coupon codes: percent or fixed amount, minimum order, validity period, usage limits (total and per customer), channel (online/POS/both), eligible customer groups.
- AD-121 Product/category sale campaigns: discounted price or percentage for a period.
- AD-122 Free-shipping threshold.
- AD-123 Stacking policy between promotions and wholesale/tier prices. **(D-08)**

### 4.14 Slider and banner
- AD-130 Slider CRUD (see CW-10) with scheduling and ordering.
- AD-131 Banner positions (home tiles, wide banner) with image, text, link, scheduling.

### 4.15 Dashboard
- AD-140 Today / this month: revenue, order count, gross profit, average order value, split by channel.
- AD-141 Orders waiting for action, low-stock and near-expiry alerts, top debtors, top products.

### 4.16 Reports
- AD-150 Revenue by day/week/month, by channel, category, product, cashier, payment method.
- AD-151 Gross profit: revenue, COGS, margin by period/product/category.
- AD-152 Inventory: stock on hand and value, movements, expiry, write-offs.
- AD-153 Receivables: debt balance, ageing, collections.
- AD-154 Customer: top customers, purchases per customer, group split.
- AD-155 Export to Excel/CSV.

### 4.17 Notifications
- AD-160 When an order payment succeeds, notify the admin by Zalo **and** email at the same time (original requirement). **(D-02)**
- AD-161 In-app admin notifications: new online order, payment received, low stock, near expiry, wholesale request.
- AD-162 Customer emails: registration, order placed, status changes, password reset.
- AD-163 Notifications are sent through queued jobs with retry and a delivery log; a failed notification never blocks or rolls back the business transaction.

### 4.18 Settings
- AD-170 Store profile: name, logo, address, phone, email, tax code, bank account for transfers.
- AD-171 Order/shipping settings: shipping fee rules, free-shipping threshold, pick-up, order code format.
- AD-172 Payment method switches and gateway credentials (stored encrypted).
- AD-173 Inventory settings: default low-stock threshold, default minimum shelf life, near-expiry warning days.
- AD-174 Notification settings: recipients, Zalo and SMTP configuration, templates.
- AD-175 Receipt settings: header/footer text, paper width.
- AD-176 Audit log viewer for important administrative changes.

## 5. POS

- POS-01 Product lookup by barcode scanner (keyboard-wedge input), SKU, or name search with instant results. Scanning adds one unit to the cart immediately.
- POS-02 Customer selection by phone/name; quick-create a customer at the counter.
- POS-03 Walk-in customer is the default; it uses the retail price list and cannot buy on credit.
- POS-04 Pricing comes from the same Pricing service as the website: selecting a wholesale customer reprices the cart.
- POS-05 Cart: change quantity, remove line, line note, clear cart; hold a bill and resume it later (parked sales).
- POS-06 Discount: line or bill discount by amount or percent, limited by permission and a configurable maximum; coupon codes. Every manual discount records who gave it and why.
- POS-07 Payment: cash (with tendered amount and change), bank transfer/QR, MoMo, ZaloPay, mixed payments, partial payment.
- POS-08 Credit: the unpaid remainder may be put on the customer's debt only for an identified customer enabled for credit.
- POS-09 Receipt: 80 mm thermal print layout through the browser; reprint. Receipt shows store data, items, discounts, payments, change, remaining debt.
- POS-10 Order history: today's sales of the cashier, search, reprint, start a return (with permission).
- POS-11 Stock is allocated FEFO and deducted at the moment of sale, in one transaction with order and payment.
- POS-12 Cash shift: open with float, close with counted cash, expected vs actual report. **(D-11)**
- POS-13 Keyboard shortcuts and a layout optimised for desktop and tablet at the counter.
- POS-14 The POS requires a network connection to the server; offline selling is out of scope. **(A-14)**
- POS-15 Each bill line keeps the selling unit chosen or scanned; units are never merged or substituted. When a unit is short and another unit of the product has stock, the POS says so and offers an explicit conversion to permitted users.

## 6. Non-functional requirements

- NF-01 Stack: PHP 8.2, Laravel 12, Blade, jQuery/AJAX, MySQL 8 InnoDB. No SPA framework.
- NF-02 Architecture: modular monolith; thin controllers; services/actions; repositories where they add value; Form Requests, Policies, Events, Listeners, Jobs.
- NF-03 Money: `DECIMAL` storage, integer-safe arithmetic (no floats), VND, rounding rules defined once in a shared Money helper.
- NF-04 Consistency: order placement, payment posting, stock movement and ledger posting are transactional and safe under concurrent requests (row locks, unique constraints, idempotency keys).
- NF-05 History: orders keep price and cost snapshots; financial rows and stock movements are never deleted; corrections are reversal entries.
- NF-06 Audit: important administrative changes are recorded with actor, time, before/after values.
- NF-07 Security: CSRF, XSS-safe output, validated input, hashed passwords, rate limiting, signed gateway callbacks, encrypted secrets, least-privilege RBAC, no direct object reference leaks between customers.
- NF-08 Performance: catalog pages under ~1 s on typical hardware; POS scan-to-cart perceived as instant (target < 300 ms server time); indexed search; eager loading; caching of catalog/price data with explicit invalidation.
- NF-09 Responsive storefront (desktop, tablet, mobile) faithful to the supplied design; admin responsive; POS for desktop/tablet.
- NF-10 Localisation: Vietnamese texts through Laravel lang files; `Asia/Ho_Chi_Minh` timezone; VND format `1.234.567 ₫`.
- NF-11 Operations: queue worker and scheduler, structured logs, database backups, environment-based configuration.
- NF-12 Quality: automated tests for pricing, FEFO allocation, order placement, payment and ledger posting; static analysis and code style checks at each phase gate.

## 7. Out of scope (not requested)

Multi-store, multi-warehouse, marketplace vendors, multi-currency, multi-language switching, blog, product comparison, mobile apps, loyalty points, automatic wholesale upgrade, customer credit limits, e-invoice integration, shipping-carrier integration, offline POS. Several of these appear in the design screenshots because the screenshots come from a general-purpose theme; see [design-analysis.md](design-analysis.md).
