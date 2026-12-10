# MVP Scope

No confirmed requirement is removed from the project. This document only orders delivery: what the first release needs to run the store, what follows soon after, and what is a later extension. Requirement IDs refer to [requirements.md](requirements.md).

A rule used for classification: **anything that shapes the database or the money/stock core is designed in from the start, even if its screens come later.** Retrofitting batches, price history, ledgers or pack units into a live system is expensive and risky; adding a report is not.

## 1. Must-have for the initial release

The store can sell online and at the counter, keeps correct stock, prices, money and debt.

| Area | Included |
|---|---|
| Auth, Admin, Role | Customer and admin login, password reset; manager accounts; roles and permissions enforced everywhere (CW-01–06, AD-01–02, AD-10–11, AD-20–22) |
| Customer | Customer CRUD and search, groups RETAIL/WHOLESALE, manual group change with audit, wholesale request and approval, credit-enabled flag, address book (AD-30–34, CW-70–72, CW-90–91) |
| Category, Brand | Full management, featured categories (AD-40–42) |
| Product | Products, variants, dynamic attributes, images, barcodes, shelf-life rules; packaging units with integer conversion factors, each unit priced and stocked on its own; whole-number quantities (AD-50–55) |
| Pricing | Multiple price lists, group defaults, per-variant prices, quantity tiers, price history, cost history, resolution with fallback (AD-60–64) |
| Inventory | Batches with expiry and stock per unit, goods receipt in several units, FEFO allocation within the requested unit, reservation/issue/release, explicit stock conversion between units with reversal, adjustments and write-off, movement ledger, stock views, low-stock and expiry lists (AD-70–74, AD-76) |
| Supplier | Supplier CRUD; goods receipt against a supplier (AD-80, simplified AD-81) |
| Storefront | Home with slider and featured categories, catalog, search and filters, product detail with variants, cart and mini-cart, checkout, order confirmation (CW-10–55) |
| Payment | Cash/COD, bank transfer with manual confirmation, buy on credit; payment records, manual payment entry, refunds as records; gateway abstraction ready (CW-60, CW-61, CW-64, AD-100–101, AD-103) |
| Order | Order management and search, status workflow, cancellation with stock restoration, status history, printing (AD-90–94, CW-80–82) |
| Credit | Ledger, balance, repayment with allocation, debt list, customer debt view (AD-110–112, CW-73) |
| POS | Barcode/name lookup, customer selection and walk-in, shared pricing, cart, permissioned discount, cash/transfer/mixed/partial payment, credit, receipt printing, today's orders (POS-01–11, POS-13) |
| Slider | Slider and banner management (AD-130–131) |
| Promotion | Coupons (percent/fixed, minimum order, period, limits), free-shipping threshold (AD-120, AD-122) |
| Notification | Email and in-app notification to admin on paid order and new order; customer order emails; queued with log (AD-160 email part, AD-161–163) |
| Report | Dashboard basics; revenue and gross profit by period; stock on hand; debt list (AD-140–141, basic AD-150–153) |
| Setting | Store profile, shipping rules, payment switches, inventory defaults, receipt texts, audit log viewer (AD-170–176) |
| Quality | Automated tests on pricing, FEFO, order placement, payments and ledger; concurrency tests on stock and balance |

## 2. Important, can follow shortly after the first release

| Area | Included | Why it can wait |
|---|---|---|
| Payment | MoMo and ZaloPay online gateways (CW-62, CW-63, AD-102) | Depends on merchant accounts and gateway approval (D-01). The abstraction is in MVP, so adding them changes no core logic. |
| Notification | Zalo notification to admin (AD-160 Zalo part) | Depends on a verified Zalo Official Account and approved templates (D-02). Email covers the need meanwhile. |
| Order | Returns and refunds workflow with restock (AD-95), admin-created phone orders (AD-93), re-order (CW-83) | Data model is prepared in MVP; early returns can be handled with stock adjustment + manual refund record. |
| POS | Parked bills, cash shifts with counting (POS-05 hold, POS-12), POS returns (POS-10 return part) | Useful daily, not blocking first sales. |
| Supplier | Full purchase orders with partial receipts (AD-81) | Direct goods receipt is enough to start. |
| Promotion | Sale campaigns by product/category with schedule (AD-121), stacking options (AD-123) | Coupons cover the first promotions. |
| Credit | Ageing report, statements, write-offs (AD-110 ageing, AD-113–114) | Ledger and balance are in MVP. |
| Report | Reports by category, product, cashier, payment method; inventory movement and expiry reports; exports (AD-150–155 full) | Read-only additions. |
| Pricing | Price preview tool (AD-65); per-customer price list override | Convenience. |
| Product | Spreadsheet import/export (AD-56) | Needed when the catalog is large; manual entry works at first. |
| Inventory | Stock-take sessions (AD-75) | Adjustments cover corrections. |

## 3. Future extensions

Not requested today; the architecture leaves room for them.

- Supplier payables and supplier returns (AD-82, AD-83).
- Automatic bank-transfer reconciliation; gateway refund by API.
- Two-factor authentication for admins (AD-03).
- Wishlist, product reviews and ratings, newsletter.
- Loyalty points, customer store credit.
- SMS/Zalo messages to customers.
- E-invoice (VAT) integration; VAT breakdown.
- Shipping-carrier integration and delivery tracking.
- Batch override at POS; offline-capable POS.
- Additional customer groups and time-limited price lists per campaign (already supported by data, need screens).
- Multiple stores or warehouses (would be a significant redesign of Inventory; deliberately out of scope).

## 4. Confirmed requirements — where each lands

| Confirmed decision | Release |
|---|---|
| One store, one warehouse | MVP |
| RETAIL and WHOLESALE groups, manual approval, no auto-upgrade | MVP |
| No credit limit; admin manages debt | MVP |
| Multiple price lists; default list per group | MVP |
| Online and POS orders on one shared core | MVP |
| Batches, expiry dates, FEFO | MVP |
| Variants and dynamic attributes | MVP |
| Cost and selling price history | MVP |
| VND | MVP |
| Payment by cash, bank transfer, debt | MVP |
| Payment by MoMo, ZaloPay | Shortly after (external dependency) |
| Notify admin by email on paid order | MVP |
| Notify admin by Zalo on paid order | Shortly after (external dependency) |
| Revenue and profit reporting | MVP (basic), extended after |
| Slider management, featured categories | MVP |
