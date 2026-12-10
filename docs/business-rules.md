# Business Rules

Rules are numbered `BR-<area>-<n>`. A rule marked **Confirmed** comes directly from the confirmed business decisions. A rule marked **Proposed** is my recommendation and rests on an assumption (§18) or an open decision (§19) — it is not final until approved.

## 1. Customer group approval

- BR-CG-1 **Confirmed.** Groups at launch: `RETAIL`, `WHOLESALE`. Groups are data, not code, so more can be added.
- BR-CG-2 **Confirmed.** A new customer is `RETAIL`. Only an admin with the right permission changes a customer's group. There is no automatic upgrade based on spend or volume.
- BR-CG-3 **Proposed (A-01).** A customer may submit a wholesale request (business name, tax code if any, address, note). Request states: `PENDING → APPROVED | REJECTED`. One open request per customer. An admin may also change the group directly without a request.
- BR-CG-4 Every group change is audited: actor, time, old group, new group, reason.
- BR-CG-5 A group change affects pricing of future carts and orders only. Open carts are repriced at next view; placed orders never change.
- BR-CG-6 The walk-in customer is permanently `RETAIL`.

## 2. Price list assignment and price resolution

Pricing is the single source of truth for "what does this buyer pay for this variant at this quantity, right now".

- BR-PR-1 **Confirmed.** Multiple price lists; each customer group has a default price list.
- BR-PR-2 One price list is flagged as the **base list** (the retail list). It must hold a price for every sellable variant; a variant without a base price cannot be sold.
- BR-PR-3 Resolution order for a buyer:
  1. the customer's own price list, if an admin assigned one (**Proposed, A-02**);
  2. otherwise the default price list of the customer's group;
  3. if that list has no valid price for the variant, fall back to the base list.
  Guests and the walk-in customer use the `RETAIL` group's list.
- BR-PR-4 A price list and each price row can have a validity period. Only rows valid at the pricing moment are considered.
- BR-PR-5 Resolution returns the unit price **and its explanation** (list, tier, promotion applied), which is stored in the order snapshot.
- BR-PR-6 **Confirmed.** Selling price history is preserved: a price change closes the old row and inserts a new one; rows are never updated in place or deleted.
- BR-PR-7 The cart never stores a trusted price. The price is fixed only when the order is placed, by snapshot into the order line.
- BR-PR-8 Prices are tax-inclusive VND with no decimals in presentation (**A-05**).

## 3. Quantity-based pricing

- BR-QT-1 A price row has a `min_quantity` (default 1). Several rows for the same list and variant form tiers.
- BR-QT-2 The tier used is the one with the highest `min_quantity` that is ≤ the line quantity. The tier price applies to the **whole** line quantity (not only the units above the threshold).
- BR-QT-3 Tiers are evaluated per order line (per variant). Quantities of different variants are not combined (**A-03**).
- BR-QT-4 Within one list and variant, a higher tier must not have a higher unit price than a lower tier (validated on save).
- BR-QT-5 Tiers are resolved inside the chosen list only; if fallback to the base list happens, the base list's tiers apply.

## 4. Product variants

- BR-PV-1 **Confirmed.** Products support variants and dynamic attributes.
- BR-PV-2 The **variant** is the product item (one flavour, one size). Every product has at least one variant; a simple product has one default variant. A variant is priced, stocked and sold through its **units** (BR-PV-7).
- BR-PV-3 Attributes are admin-defined. A *variant attribute* (flavour, size) generates variants by combination; a *descriptive attribute* (origin, ingredients) is information only and is also usable as a search filter.
- BR-PV-4 SKU is unique per variant. Barcode is unique across all variants; a variant may have several barcodes.
- BR-PV-5 A variant that has ever been sold, received or moved is never hard-deleted; it is deactivated. Its SKU cannot be reused.
- BR-PV-6 Changing the attribute combination of a variant with history is forbidden; create a new variant instead.
- BR-PV-7 **Confirmed (Phase 2 correction).** A variant has one or more packaging units (can, pack, carton…). Each unit has its own name and symbol, optional SKU, barcodes, selling prices, purchase cost and **its own stock**. Exactly one unit is the variant's reconciliation basis (factor 1); every other unit has a positive integer conversion factor relative to it. Units keep their identity: 1 carton and 24 cans are never shown or handled as 48 cans.
- BR-PV-8 **Confirmed (Phase 2 correction).** Quantities are whole numbers everywhere and conversion factors are positive integers. Fractional selling and fractional stock are not supported.
- BR-PV-9 A unit can be enabled or disabled separately for purchasing, online selling and POS selling. Its factor cannot be changed once it has stock transactions; a unit with history is deactivated, never deleted. A different pack size is a new unit.
- BR-PV-10 Stock moves between units only by an explicit conversion (BR-IN-10). Two units of a variant are convertible when the quantities match in whole numbers through their factors.

## 5. Inventory batches

Inventory is the single source of truth for stock quantity and stock cost.

- BR-IN-1 **Confirmed.** One warehouse. Stock is managed in batches with expiry dates.
- BR-IN-2 A batch belongs to one variant and carries batch code, manufacture date (optional), expiry date and status. Its stock is held **per unit**: for each unit, on-hand quantity, reserved quantity and the total cost of that quantity. Available = on hand − reserved, per unit.
- BR-IN-3 Batches are created only by goods receipt, opening balance, customer return (restock) or positive adjustment.
- BR-IN-4 Expiry date is mandatory for products flagged as expiry-tracked. Products that do not expire have batches with no expiry date; those batches are allocated in order of receipt (see BR-FE-2).
- BR-IN-5 **Confirmed.** Every stock change is recorded as an immutable movement in the unit it happened in: type (`RECEIPT`, `RESERVE`, `RELEASE`, `SALE_ISSUE`, `RETURN_IN`, `CONVERT_OUT`, `CONVERT_IN`, `ADJUST_IN`, `ADJUST_OUT`, `WRITE_OFF`), batch, unit, conversion factor at the time, quantity, cost moved, source document, actor, time. Balances are a cached projection of the movements and must always equal their sum.
- BR-IN-6 On-hand and available quantity may never go below zero. This is enforced inside the transaction with row locks, and by a database check constraint.
- BR-IN-7 Totals are kept per variant **and unit** (on hand, reserved, available) as the sum of that unit's balances across batches. A variant-wide figure exists only as a reconciliation value (quantity × factor).
- BR-IN-8 Expired batches are not sellable. They stay in stock until written off by an adjustment, which records the loss at batch cost.
- BR-IN-9 **Confirmed.** Cost history is preserved: each receipt line records the cost per received unit as entered; each batch-and-unit balance carries its own total cost; a cost history row is written per unit when its purchase cost changes.
- BR-IN-10 **Confirmed (Phase 2 correction).** Stock conversion is an explicit operation by an authorised user: it deducts whole units of one unit and adds the equivalent whole units of another unit of the same variant, inside one batch, in one transaction. It preserves the quantity in the reconciliation basis and the total batch cost, records both units, both quantities, the factors used, batch, warehouse, user, time and reason, cannot make stock negative, and cannot be submitted twice. It is corrected only by a reversing conversion, never by deletion.
- BR-IN-11 The system never converts stock on its own. If the requested unit is short while another unit has stock, the sale stops and a conversion must be posted first.

## 6. FEFO allocation

- BR-FE-1 **Confirmed.** Stock is allocated First Expired, First Out.
- BR-FE-2 FEFO is applied **within the requested unit**. Allocation order among sellable batches that hold that unit: earliest expiry date first; batches without expiry after dated ones; ties broken by earliest receipt date, then batch id.
- BR-FE-3 A batch is sellable when it has available quantity, is not blocked, and `expiry_date − today ≥ minimum shelf-life days` of the product (default 0; **A-08**).
- BR-FE-4 One order line can be served from several batches, always in the line's own unit. Each (order line, batch, unit, quantity, cost taken) is stored as an **allocation** row.
- BR-FE-5 Allocation locks the candidate batch rows (`SELECT … FOR UPDATE`, in a fixed order by id to avoid deadlocks) inside the order transaction. If the total available is insufficient the whole operation fails; nothing is partially allocated.
- BR-FE-6 Staff cannot choose batches when selling. A permissioned override at POS is a future extension.
- BR-FE-8 When an earlier-expiring batch holds stock only in a unit other than the one being sold, the system shows a FEFO advisory proposing a conversion; it does not convert or substitute by itself.
- BR-FE-7 **Proposed (D-07).** Online orders reserve stock by FEFO allocation when the order is placed, and the reservation is turned into an issue when goods leave the store. POS sales allocate and issue in one step.

## 7. Status model

Four independent dimensions. They are stored separately and never merged into one field.

### 7.1 Order status (fulfilment progress)

| Status | Meaning |
|---|---|
| `PENDING` | Online order placed, waiting for store confirmation. Stock reserved. |
| `CONFIRMED` | Store accepted the order. |
| `PROCESSING` | Being picked and packed. |
| `READY` | Packed; waiting for courier or customer pick-up. |
| `SHIPPING` | Handed to delivery. Stock issued. |
| `COMPLETED` | Customer received the goods. Sale is recognised. |
| `CANCELLED` | Cancelled before completion. Terminal. |

Returns do not change order status; they are separate return documents, and the order shows a derived "returned: none / partial / full" indicator.

### 7.2 Payment status (derived from posted payments)

| Status | Condition |
|---|---|
| `UNPAID` | paid = 0 |
| `PARTIALLY_PAID` | 0 < paid < total |
| `PAID` | paid ≥ total |
| `PARTIALLY_REFUNDED` | some money refunded |
| `REFUNDED` | all paid money refunded |

"Paid" means real money received. An amount put on customer debt is **not** paid.

### 7.3 Inventory status of an order

| Status | Meaning |
|---|---|
| `NOT_ALLOCATED` | No stock held (draft / parked bill). |
| `RESERVED` | Batches allocated, quantity counted as reserved. |
| `ISSUED` | Stock left the warehouse; reserved → deducted. |
| `RELEASED` | Reservation released by cancellation. |
| `PARTIALLY_RETURNED` / `RETURNED` | Goods came back through a return. |

### 7.4 Customer debt status

Per order: `NONE` (nothing on credit), `OUTSTANDING` (amount on credit not fully repaid), `SETTLED` (repaid), `WRITTEN_OFF`.
Per customer: balance = sum of the ledger; `NO_DEBT` or `IN_DEBT`, plus ageing buckets.

An order can therefore be, for example, `COMPLETED` + `PARTIALLY_PAID` + `ISSUED` + `OUTSTANDING`.

## 8. Online order lifecycle

- BR-OO-1 Placement is one transaction: validate cart → resolve prices → apply promotions → compute shipping → FEFO-reserve stock → create order with snapshots → create pending payment (if a gateway method) → clear cart. On any failure nothing is saved.
- BR-OO-2 Allowed transitions: `PENDING → CONFIRMED → PROCESSING → READY → SHIPPING → COMPLETED`; pick-up orders go `READY → COMPLETED`. Skipping forward is allowed for staff (e.g. `CONFIRMED → SHIPPING`) but never backward. `CANCELLED` is reachable from any state before `COMPLETED`, with rules in §12.
- BR-OO-3 Stock is issued at `SHIPPING` (delivery) or at `COMPLETED` (pick-up).
- BR-OO-4 **Proposed (D-07).** An order with an online gateway method that is not paid within a configurable time (default 30 minutes) is cancelled automatically and its reservation released. COD, bank-transfer and credit orders wait for staff confirmation and do not expire automatically.
- BR-OO-5 Every transition writes a status history row (from, to, actor, time, note) and fires a domain event.
- BR-OO-6 After placement the order's items and prices are immutable. A change is done by cancelling and re-ordering, or — before `PROCESSING` — by a permissioned edit that re-runs pricing and allocation as one transaction (later feature).
- BR-OO-7 The order stores snapshots: customer name/phone, delivery address, per line product name, variant name, SKU, unit, quantity, list price, unit price, discount, line total, price explanation; and after issue, cost per allocation.

## 9. POS order lifecycle

- BR-PO-1 A POS cart is a draft held in the POS session; parked bills are drafts stored server-side. Drafts hold no stock.
- BR-PO-2 Checkout is one transaction: resolve prices → apply discounts → FEFO allocate **and issue** → create order as `COMPLETED` → post payments → post debt for any remainder (if permitted) → produce receipt data.
- BR-PO-3 A POS order is created directly in `COMPLETED` / `ISSUED`; there is no pending stage because goods are handed over immediately.
- BR-PO-4 A POS sale to the walk-in customer must be fully paid.
- BR-PO-5 A completed POS sale is never edited or cancelled; a mistake is corrected by a return/refund (same-day void is a return with full restock, restricted by permission).
- BR-PO-6 POS and online orders use the same order tables, numbering scheme (with a channel prefix), pricing, inventory, payment and credit services. The channel is an attribute of the order.

## 10. Payment lifecycle

Payment is the single source of truth for money actually received or returned.

- BR-PM-1 Methods: `CASH`, `BANK_TRANSFER`, `MOMO`, `ZALOPAY`. `COD` is cash collected at delivery (recorded as `CASH` when collected). **"Credit / nợ" is not a payment method in the data model** — it is the decision to leave an amount unpaid and post it to the customer's debt ledger. It is offered next to the payment methods in the UI.
- BR-PM-2 A payment row: order (or debt repayment), method, amount, direction (`IN`/`REFUND`), status, gateway reference, received by, time.
- BR-PM-3 Payment transaction status: `PENDING → SUCCEEDED | FAILED | CANCELLED | EXPIRED`. Only `SUCCEEDED` rows count toward the order's paid amount.
- BR-PM-4 Gateway callbacks (IPN) are verified by signature, matched by our transaction reference, and processed idempotently: a repeated callback does not post twice. The browser return URL is never trusted as proof of payment.
- BR-PM-5 The amount confirmed by the gateway must equal the expected amount; a mismatch is flagged for manual review and not auto-posted.
- BR-PM-6 Bank transfers are confirmed manually by a permissioned user (automatic bank reconciliation is a future extension).
- BR-PM-7 Payments are never edited or deleted. Corrections are made by a reversal/refund row linked to the original.
- BR-PM-8 When an order becomes fully paid, the "order paid" event fires and the admin is notified by Zalo and email (queued, outside the transaction).
- BR-PM-9 Overpayment is not stored on an order: cash overpayment is returned as change at POS; for transfers the excess is flagged for manual refund (**A-11**).

## 11. Partial payment

- BR-PP-1 An order can receive several payments, with different methods, at different times.
- BR-PP-2 Online: a customer pays in full, or chooses credit for the full amount (if enabled). Partial prepayment online is not offered in MVP (**A-12**); staff can record partial payments on any order in admin.
- BR-PP-3 POS: mixed and partial payment are allowed. Whatever is unpaid at the end of checkout must be put on credit, which requires an identified, credit-enabled customer; otherwise the sale cannot be completed.
- BR-PP-4 `paid_amount` on the order is a cached sum of succeeded payments minus refunds, updated in the same transaction as the payment row under a lock on the order.

## 12. Customer credit ledger

Credit is the single source of truth for what a customer owes.

- BR-CR-1 **Confirmed.** No credit limit. Admin manages customer debt.
- BR-CR-2 **Proposed (D-04).** Only customers flagged `credit_enabled` by an admin can buy on credit. Default is off. The walk-in customer can never be enabled.
- BR-CR-3 The ledger is append-only. Entry types: `ORDER_CHARGE` (+), `PAYMENT` (−), `RETURN_CREDIT` (−), `ADJUSTMENT` (±), `WRITE_OFF` (−). Each entry stores amount, balance after, reference document, actor, note, time.
- BR-CR-4 Debt is recognised when goods are handed over with an unpaid amount under credit terms: at POS checkout; for online orders at `COMPLETED`. Before that moment an unpaid order is simply an unpaid order, not debt. Cancelling before hand-over therefore creates no ledger entries.
- BR-CR-5 A COD order that is delivered but not paid is not automatically debt; staff either record the cash or explicitly convert the remainder to debt (permission required).
- BR-CR-6 Customer balance is a cached value on the customer, updated in the same transaction as the ledger insert, under a row lock on the customer. Balance must always equal the sum of ledger entries (verified by a reconciliation check).
- BR-CR-7 A repayment is a payment (`CASH`/`BANK_TRANSFER`…) plus a `PAYMENT` ledger entry, allocated to open orders oldest-first unless the user picks orders. Allocation rows record how much of the repayment settled which order; the order's paid amount and debt status are updated.
- BR-CR-8 A repayment larger than the outstanding balance is not accepted (**A-11**).
- BR-CR-9 Adjustments and write-offs need a dedicated permission and a mandatory reason, and are audited.
- BR-CR-10 A customer with outstanding debt cannot be deleted. Customers are deactivated, never hard-deleted, once they have any order.

## 13. Order cancellation and stock restoration

- BR-CA-1 A customer may cancel their own order only while `PENDING` (**A-10**). Staff may cancel any order before `COMPLETED` with a reason and permission.
- BR-CA-2 Cancelling a `RESERVED` order releases the reservation: allocation rows are closed and `RELEASE` movements written; the same batches get their availability back.
- BR-CA-3 Cancelling an order that is already `ISSUED` (in `SHIPPING`, i.e. failed delivery) returns goods to stock by `RETURN_IN` movements into the **original batches** at their original cost, after staff confirms the goods are back and sellable. Unsellable goods are written off instead.
- BR-CA-4 If money was received, cancellation creates a refund obligation: the order's payment status becomes refundable and a refund must be recorded (cash/transfer manually; gateway refund manually in the gateway portal in MVP).
- BR-CA-5 Cancellation, release of stock and status change happen in one transaction and are idempotent (cancelling twice does nothing the second time).
- BR-CA-6 Coupon usage consumed by a cancelled order is given back.
- BR-CA-7 A cancelled order is kept forever with its history.

## 14. Revenue recognition

- BR-RV-1 **Proposed (D-06).** Revenue is recognised when the sale is completed — at POS checkout, and for online orders when the order becomes `COMPLETED` — regardless of whether it has been paid (accrual basis). The recognition date is stored on the order.
- BR-RV-2 Net revenue of an order = sum of line totals after discounts − order-level discount. Shipping fee charged to the customer is reported separately as shipping income, not product revenue.
- BR-RV-3 Cancelled orders produce no revenue. Returns reduce revenue in the period of the return (not retroactively).
- BR-RV-4 Cash collected is reported separately (cash-flow view by payment date and method), so the owner can see both "sold" and "collected".
- BR-RV-5 Prices are treated as tax-inclusive; VAT is not split out (**A-05**).

## 15. Cost of goods sold

- BR-CO-1 **Confirmed.** Historical cost snapshots are preserved.
- BR-CO-2 COGS uses **actual batch cost per unit**: each allocation takes its cost from the balance of the batch and unit it was issued from, as a proportional share of that balance's total cost (the last unit takes the remainder, so cost is consumed exactly). Because allocation is FEFO, COGS follows the physical flow. Average cost is informational only.
- BR-CO-3 The cost taken is stored on the allocation row at issue time, and the order line stores its total cost. Later changes to costs, balances or conversions never change a past order's COGS.
- BR-CO-4 A balance's cost comes from the goods receipt lines posted to it (quantity × purchase cost per received unit, **A-06**: without allocating freight or other landed costs) and from conversions into it. A conversion moves cost between two unit balances of the same batch and never changes the batch's total cost.
- BR-CO-5 COGS is recognised at the same moment as revenue.

## 16. Gross profit

- BR-GP-1 Gross profit = net revenue − COGS, per line, order, product, category, channel and period.
- BR-GP-2 Margin % = gross profit ÷ net revenue.
- BR-GP-3 Order-level discounts are allocated to lines pro rata by line total for per-product profit reports.
- BR-GP-4 Stock write-offs (expiry, damage) are reported as inventory loss, separately from gross profit.
- BR-GP-5 Reports read from the order snapshots, never from current prices or costs.

## 17. Refunds and returns

- BR-RT-1 **Proposed (D-13).** Returns are accepted against `COMPLETED` orders only, within a configurable number of days, with staff permission.
- BR-RT-2 A return is its own document linked to the order: lines (order line, quantity, reason, condition), refund amount, refund method.
- BR-RT-3 Returned quantity per line cannot exceed sold quantity minus quantity already returned.
- BR-RT-4 Refund value per unit = the net unit price actually paid on that line (after discounts), so promotions cannot be exploited.
- BR-RT-5 Stock effect by condition: *sellable* → `RETURN_IN` into the original batch at its original cost; *not sellable* → no restock, recorded as loss.
- BR-RT-6 Money effect, in this order: first reduce the customer's outstanding debt on that order (`RETURN_CREDIT` ledger entry), then refund the rest by cash/transfer as a `REFUND` payment row.
- BR-RT-7 A return reverses revenue and COGS for the returned quantity in the return period.
- BR-RT-8 Refunds through MoMo/ZaloPay are executed manually in the gateway portal and recorded in the system (API refund is a future extension).

## 18. Assumptions

These fill gaps so the analysis is complete. Each one should be confirmed or corrected.

| ID | Assumption |
|---|---|
| A-01 | Customers can submit a wholesale request online; admins decide. Admins can also change groups directly. |
| A-02 | An individual customer may optionally be given their own price list that overrides the group default. |
| A-03 | Quantity tiers apply per variant line; no mix-and-match across variants. |
| A-04 | Wholesale prices are hidden from guests and retail customers. |
| A-05 | All prices are tax-inclusive. No VAT breakdown and no e-invoice in the first release. |
| A-06 | Batch cost is the supplier purchase price only (no freight allocation). |
| A-07 | The storefront shows stock state, not exact quantities. |
| A-08 | Expired stock can never be sold. A minimum remaining shelf life per product is configurable, default 0 days. |
| A-09 | Order codes are human-readable and sequential per day with a channel prefix (e.g. `ON-261128-0001`, `POS-261128-0001`). |
| A-10 | Customers can cancel their own order only while it is `PENDING`. |
| A-11 | No customer wallet/store credit: overpayments are refunded, repayments cannot exceed the debt. |
| A-12 | Online checkout is "pay in full" or "all on credit". Partial payments are recorded by staff or at POS. |
| A-13 | Shipping is done by the store's own staff; no carrier integration. |
| A-14 | POS works online only. |
| A-15 | Money is rounded to whole đồng; percentage results are rounded half-up to the nearest đồng. |

## 19. Missing or ambiguous business decisions

**Needed before Phase 2 (they change the database):**

| ID | Decision | Recommendation |
|---|---|---|
| D-09 | Packaging units | **Decided (Phase 2 correction):** units are independently stocked, priced and sold; stock per batch and unit; explicit conversion between units; integer factors against a per-variant reconciliation basis. See BR-PV-7 to BR-PV-10, BR-IN-10, BR-IN-11. |
| D-10 | Quantity precision | **Decided (Phase 2 correction):** whole numbers only; no fractional selling or stock. |
| D-03 | Login identifier and password recovery | **Partly decided (owner, 2026-12-05):** customers log in with **either email or phone number**. A forgotten password can be recovered through **either channel**: by email, or by phone/Zalo. Still open: (a) whether recovery sends a new password (owner's wording) or a one-time code / reset link (recommended, see PROJECT_PROGRESS.md); (b) which of phone and email is mandatory at registration; (c) guest checkout (recommendation: none). |
| D-04 | Who may buy on credit? | Only customers an admin flags as credit-enabled; either group may be flagged. |
| D-07 | When is stock held for online orders, and do unpaid gateway orders expire? | Reserve at placement; auto-cancel unpaid gateway orders after 30 minutes. |
| D-12 | Should the system track what the store owes suppliers (payables)? | Record purchase costs and receipts now; supplier debt tracking as a later extension, with tables designed so it can be added. |
| D-05 | Delivery model: areas served, fee rules, pick-up at store? | Pick-up plus own delivery with a flat fee and a free-shipping threshold, both in settings. |
| D-06 | Revenue basis: when delivered (accrual) or when paid (cash)? | Accrual at completion, with a separate cash-collected report. |

**Needed before the related phase:**

| ID | Decision | Recommendation |
|---|---|---|
| D-01 | MoMo and ZaloPay: real gateway integration (requires business merchant accounts and their approval), or manual confirmation of QR transfers? | Build a gateway abstraction; ship cash, COD, bank transfer (VietQR) first; add MoMo/ZaloPay once merchant credentials exist. |
| D-02 | Zalo notification channel: Zalo Official Account + ZNS (needs a verified OA, approved templates and has a per-message fee). Do you have a verified OA? | Email + in-app from day one; Zalo behind a channel interface, enabled once the OA is ready. |
| D-08 | Can coupons/promotions be combined with wholesale or tier prices? | Promotions apply to retail-list prices only by default; a per-promotion switch can allow wholesale. One coupon per order. |
| D-11 | Does the store need cashier shifts with cash counting? | Yes, simple open/close shift with expected vs counted cash. |
| D-13 | Return policy: time window, which goods are returnable, who approves? | Configurable window (default 3 days), staff approval, fresh/chilled goods non-returnable by product flag. |
| D-14 | Store brand: name, logo, colours. The screenshots show the theme's demo brand "Supgor", which cannot be used. | Provide a name and logo; I keep the visual system and swap the brand. |
| D-15 | Should customers be able to review/rate products and keep a wishlist (both are in the design)? | Wishlist later; reviews later with moderation; hide the widgets until then. |
| D-16 | May staff sell below cost or below a minimum price? | Warn at POS, require a permission to proceed. |
