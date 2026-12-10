# Database Design

Phase 2 design for MySQL 8 (InnoDB). No migrations exist yet; this document is the specification they will be written from.

**Revision 2 (Phase 2 correction):** inventory is tracked per packaging unit. Stock is no longer converted into a base unit; each unit of a variant has its own balances per batch, and moving stock between units is an explicit, recorded conversion. Quantities are whole numbers. Affected sections: §2, §3, §6, §7.2, §7.3, §8, §12.

Companion documents:

- [data-dictionary.md](data-dictionary.md) — every table and column.
- [database-indexes.md](database-indexes.md) — keys, constraints, indexes.
- [database-erd.md](database-erd.md) — seven ERD diagrams.
- Lifecycles: [order](order-lifecycle.md), [payment](payment-lifecycle.md), [inventory](inventory-lifecycle.md), [credit](credit-management.md), [financial calculations](financial-calculations.md).

## 1. Size

| Area | Tables |
|---|---|
| 1. Authentication and RBAC | 8 |
| 2. Customer and Pricing | 7 |
| 3. Product Catalog | 13 |
| 4. Inventory and Purchasing | 17 |
| 5. Sales and Orders | 11 |
| 6. Payments and Credit | 9 |
| 7. Marketing and System | 17 |
| **Business tables** | **82** |
| Laravel infrastructure tables (§10) | 6 |
| **Total** | **88** |

1,028 columns, 187 foreign keys, 78 unique constraints, 110 explicit secondary indexes, 34 check constraints.

## 2. How Phase 1 open decisions were applied

Phase 2 was started with Phase 1 marked approved and no separate answers to the open decisions, so the schema follows the Phase 1 **recommendations**, except where the project owner has since decided otherwise. D-09 and D-10 were decided in the Phase 2 correction and are now **confirmed**, not recommendations.

| Decision | Applied in the schema |
|---|---|
| D-03 login identifier | `customers.phone` unique and required (NULL only for the walk-in row); `email` optional and unique. No guest checkout: `orders.customer_id` is mandatory. |
| D-04 credit eligibility | `customers.credit_enabled`, set by an admin. |
| D-05 delivery | `orders.fulfillment_method` (DELIVERY, PICKUP, COUNTER); fee rules live in `settings`. |
| D-06 revenue basis | Accrual: `orders.revenue_date` is set at completion. Cash is reported from `payments.business_date`. |
| D-07 reservation | `inventory_reservations` at placement; `orders.payment_expires_at` for unpaid gateway orders. |
| D-09 packaging units — **confirmed** | Each unit of a variant (`product_variant_units`) is independently priced, scanned, purchased, **stocked** and sold. Stock is held per batch and unit in `inventory_batch_balances`. Moving stock between units is an explicit document (`stock_conversions`). The earlier "everything in one base unit" design is withdrawn. |
| D-10 quantity precision — **confirmed** | Whole numbers only. All quantities and conversion factors are integers; fractional selling and fractional stock are not supported. The earlier decimal-quantity design is withdrawn. |
| D-11 cash shifts | `pos_shifts`, `pos_cash_movements`. |
| D-12 supplier payables | Not tracked. Purchase orders and receipts carry totals; a `supplier_payments` table can be added later without changing existing tables. |
| D-13 returns | `order_returns`, `order_return_items`, `products.is_returnable`; window in `settings`. |
| D-08 promotion stacking | `promotions.is_stackable`, `applies_to_all_groups`, `promotion_customer_groups`. |
| D-16 selling below a floor | `product_variant_units.min_sale_price` (per unit). |
| D-01, D-02 gateways, Zalo | `payment_gateway_transactions`, `payment_gateway_callbacks`, `notification_templates.provider_template_id` — present but unused until credentials exist. |
| D-15 wishlist, reviews | Not designed (not in scope). |

## 3. Conventions

| Topic | Rule |
|---|---|
| Engine, charset | InnoDB, `utf8mb4`, collation `utf8mb4_unicode_ci`. |
| Table names | Plural snake_case. Pivots: both names, e.g. `role_permissions`. |
| Column names | snake_case; foreign keys `<singular>_id`; staff references `<verb>_by_admin_id`. |
| Primary keys | `id BIGINT UNSIGNED AUTO_INCREMENT`. Exceptions in §4. |
| Money | `DECIMAL(15,2)`. VND amounts are whole numbers; two decimals are kept so another currency would not need a schema change. Column suffix `_amount`, `_total`, `_price`, `_fee`. |
| Unit cost | `DECIMAL(15,4)`, because a case cost divided by its conversion factor is rarely a whole number. |
| Quantity | `INT UNSIGNED` whole numbers, always **in the unit of the row** (the row names its `product_variant_unit_id`). Signed `INT` for ledger changes. Conversion factors are `INT UNSIGNED ≥ 1`. Columns named `basis_quantity` hold `quantity × conversion_factor` and exist only for reconciliation and cross-unit reporting; nothing is stocked, allocated or entered in the basis. |
| Quantity vs money | Quantity precision (integers) is independent of money precision. Prices and amounts stay `DECIMAL(15,2)`, unit costs `DECIMAL(15,4)`. |
| Date and time | `DATETIME` for all timestamps (not `TIMESTAMP`, which ends in 2038 and converts silently). **Values are stored in UTC**: the application time zone is UTC and the database session is pinned to `+00:00`. Users see times in the shop time zone (`Asia/Ho_Chi_Minh`), converted by the `BusinessTime` service. Pure dates use `DATE` with suffix `_on` or `_date`. (Decided in Phase 3; the first Phase 2 draft proposed local-time storage.) |
| Business dates | Reports never derive the day from a timestamp at query time. `orders.revenue_date`, `payments.business_date`, `credit_transactions.business_date`, `order_returns.return_date` are stored `DATE` values computed **in the shop time zone** at the moment of the event, so a sale at 01:30 Vietnam time belongs to that Vietnamese day even though its UTC timestamp is on the previous day. |
| Enumerations | `VARCHAR` holding UPPER_SNAKE values backed by PHP enums. Native `ENUM` is avoided because adding a value alters the table. |
| Booleans | `TINYINT(1)`, prefix `is_` or suffix `_enabled`. |
| JSON | Only for data never filtered or joined on: price explanation, gateway payloads, audit before/after, parked bill drafts, notification data. |
| Nullability | `NOT NULL` unless absence has a meaning; that meaning is in the data dictionary. |
| Defaults | Given for status, counters, flags and amounts that start at zero. |
| Search | `search_name` columns hold a lower-case, accent-folded copy (including `đ → d`) so Vietnamese text can be found without diacritics. |

## 4. Primary-key exceptions

| Table | Key | Reason |
|---|---|---|
| `role_permissions`, `admin_roles`, `promotion_customer_groups`, `product_variant_attribute_values` | Composite of the two foreign keys | Pure pivots; the pair is the identity and the natural clustering order. |
| `admin_password_reset_tokens`, `customer_password_reset_tokens` | `email` | Shape required by Laravel's password broker. |
| `notifications` | `CHAR(36)` UUID | Shape required by Laravel's database notification channel. |
| `sessions`, `cache`, `cache_locks`, `job_batches` | String keys | Laravel infrastructure tables. |

## 5. Deletion strategy

Four policies; every table has exactly one (listed per table in the data dictionary).

| Policy | Tables | Rule |
|---|---|---|
| **Soft delete** (13) | Master data people expect to "delete": admins, customers, categories, brands, products, variants, attributes, suppliers, price lists, promotions, sliders, banners, pages | `deleted_at`. History keeps pointing at the row. Unique values (code, SKU, slug, phone) stay reserved; they are never reused. A record with dependent history is normally *deactivated* (status/is_active), and soft delete is a stronger "hide everywhere". |
| **Never deleted** (22) | Documents with state: orders, items, returns, purchase orders, receipts, batches, batch balances, reservations, allocations, adjustments, refunds, credit accounts, debts, shifts | No `deleted_at`. They end in a terminal status (CANCELLED, COMPLETED…). |
| **Append-only** (15) | Ledgers and logs: inventory transactions, stock conversions and their lines, credit transactions and allocations, payments, price list items, cost histories, status histories, audit logs, gateway callbacks | No update, no delete. A correction is a new row (reversal, refund, new price row). Two narrow, documented exceptions: `price_list_items.ends_at` is set once when a row is superseded; a `PENDING` payment moves once to its final status. |
| **Hard delete** (32) | Configuration, pivots, drafts and projections: carts, parked bills, addresses, images, settings, templates, summaries, idempotency keys | Removed freely; nothing historical depends on them because orders hold snapshots. |

Foreign keys use `ON DELETE RESTRICT` except owned children (`CASCADE`) and optional creator references on master data (`SET NULL`). No financial or stock row can be removed by a cascade.

## 6. Sources of truth and projections

| Fact | Source of truth | Cached projection (single writer) |
|---|---|---|
| Selling price now | `price_list_items` | — |
| Price paid | `order_items` snapshot | — |
| Stock quantity per unit | `inventory_transactions` | `inventory_batch_balances.on_hand_quantity/reserved_quantity`, `inventory_stocks` (Inventory) |
| Stock cost | `inventory_transactions.cost_change` | `inventory_batch_balances.total_cost`, `inventory_stocks.total_cost` (Inventory) |
| Cost of goods sold | `order_item_allocations` | `order_items.cost_total`, `orders.cost_total` (written once at issue) |
| Money received | `payments` (SUCCEEDED) | `orders.paid_amount`, `orders.refunded_amount`, `refunds.refunded_amount` (Payment via the order port) |
| Customer debt | `credit_transactions` | `customer_credit_accounts.balance`, `customer_debts.settled_amount`, `orders.debt_status` (Credit) |
| Promotion usage | `promotion_usages` | `promotions.used_count`, `coupons.used_count` (Promotion) |
| Reports | all of the above | `daily_sales_summaries`, `daily_product_sales_summaries` (Report, rebuildable) |

Each projection is updated in the same transaction as its source row and can be recomputed from the source. A scheduled reconciliation job compares them and reports any difference.

## 7. Critical structures

### 7.1 Pricing

Tables: `customer_groups`, `price_lists`, `price_list_items`; inputs from `customers`, `product_variant_units`.

**What is priced.** A price belongs to a *selling unit of a variant* (`product_variant_unit_id`) — a can and a case of the same drink have separate prices and tiers. Tier quantities are counted in that selling unit.

**Resolution algorithm** for (selling unit, quantity, buyer, time):

1. Choose the list: `customers.price_list_id` if set, otherwise `customer_groups.default_price_list_id`. Guests and the walk-in customer use the registration-default group (RETAIL). If the chosen list is inactive, soft-deleted or outside its `starts_at`/`ends_at`, use the base list.
2. In that list, take rows for the unit that are valid now (`starts_at <= now` and `ends_at` is NULL or later) with `min_quantity <= quantity`; pick the highest `min_quantity`.
3. If step 2 finds nothing, repeat it in the base list (`price_lists.is_base = 1`).
4. If still nothing, the unit is **not sellable**.

**Missing price rule.** There is no implicit price. A pack unit is never priced as "base price × conversion factor", because that would silently create prices nobody approved. A unit with no valid price in the buyer's list or the base list is hidden from add-to-cart on the storefront, rejected with a clear message at POS, and makes order placement fail. The product admin screen lists active units without a base price so the gap is visible.

**Overlapping quantity tiers.** Tiers are defined by a lower bound only (`min_quantity`), so two tiers cannot overlap: each applies from its own threshold up to the next one. The unique key (`price_list_id`, `product_variant_unit_id`, `min_quantity`, `starts_at`) prevents duplicate thresholds. A list that has tiers but none at quantity 1 falls back to the base list for smaller quantities (step 3). A higher tier priced above a lower tier is rejected on save.

**Overlap in time.** For one (list, unit, `min_quantity`) at most one row is valid at any instant. MySQL has no exclusion constraint, so the pricing service enforces it: it locks the `product_variant_units` row, closes the current row (`ends_at = new starts_at`) and inserts the new one in one transaction. Should data ever violate the rule, resolution is still deterministic: latest `starts_at`, then highest `id`.

**Validity periods.** At list level (`price_lists.starts_at/ends_at`) and row level. A future-dated row is a scheduled price change.

**History.** Rows are never overwritten, so `price_list_items` *is* the selling-price history, with who and why.

**Snapshots.** At placement the order stores the buyer's list (`orders.price_list_id`, `price_list_code`, `customer_group_id`, `customer_group_code`) and each line stores the list actually used after any fallback, the exact price row, the tier, the base-list reference price, the unit price and a JSON explanation. Nothing is read back from Pricing afterwards.

### 7.2 Inventory

Tables: `warehouses`, `inventory_batches`, `inventory_batch_balances`, `inventory_stocks`, `inventory_transactions`, `inventory_reservations`, `order_item_allocations`, `goods_receipts(+items)`, `stock_conversions(+items)`, `stock_adjustments(+items)`, `product_cost_histories`; units from `product_variant_units`.

**Units.** A variant has one or more units. Each unit has a positive integer `conversion_factor` relative to the variant's *reconciliation basis* — the one unit flagged `is_basis`, whose factor is 1. Because every unit is defined against the same basis, definitions cannot be contradictory or circular. A simple product has one unit, which is its own basis.

**Unit-specific stock.** Stock is identified by warehouse, variant, batch and unit:

```
inventory_batches            lot code, expiry date, status          (traceability, FEFO)
  └─ inventory_batch_balances  one row per unit:                     (the stock)
       on_hand_quantity, reserved_quantity, total_cost
```

A batch holding 1 carton and 24 cans has two balance rows. Nothing ever merges them into 48 cans.

**The reconciliation basis** is never a place where stock is kept. It is a multiplier: `basis quantity = quantity × conversion_factor`. It is stored next to quantities on ledger rows and document lines so that the system can prove a conversion preserved quantity, compare an order in cartons with a delivery in cans, and add up sales of different units. Users enter and read stock only in real units.

**Ledger.** Every change of a balance inserts an `inventory_transactions` row in that balance's unit, with the unit's factor at that time, signed `on_hand_change`, `reserved_change`, `basis_quantity_change`, `cost_change`, and the resulting balance figures.

**Cost.** A balance carries the total cost of its on-hand quantity. Outgoing movements take a proportional share (`total_cost × quantity ÷ on_hand`, rounded; the last unit takes the remainder), so cost is conserved exactly. Receipt lines add their own line total (quantity × the cost per received unit, as entered).

**Conversion.** `stock_conversions` / `stock_conversion_items` move whole units from one unit's balance to another unit's balance of the same variant **inside one batch**, with the matching cost. Check constraints require `source_quantity × source factor = target_quantity × target factor`; composite foreign keys require both units to belong to the line's variant. Two ledger rows (`CONVERT_OUT`, `CONVERT_IN`) sum to zero in basis quantity and in cost. Documents are immutable; a mistake is undone by a reversing conversion (`reverses_conversion_id`, unique). Duplicate submissions are stopped by a unique `idempotency_key`.

**Reservation vs allocation.** A *reservation* holds quantity on a unit balance for a placed online order. An *allocation* records quantity that actually left a unit balance for an order line, with the cost taken — the COGS record. Both are always in the unit of the order line.

**FEFO.** Applied within the requested unit: candidates are balances of that unit in sellable batches, earliest expiry first. The requested unit is never substituted.

**Totals.** `inventory_stocks` holds per-variant, per-unit sums for fast reads and is the row stock operations lock first.

**Guards.** Unsigned quantities, `reserved ≤ on_hand`, and "an empty balance carries no cost" are check constraints.

Details and worked examples: [inventory-lifecycle.md](inventory-lifecycle.md).

### 7.3 Orders

Tables: `orders`, `order_items`, `order_discounts`, `order_status_histories`, `order_returns(+items)`; drafts in `carts(+items)`, `pos_held_bills`.

- **One table for both channels**: `channel` = ONLINE or POS.
- **Registered and walk-in customers**: `customer_id` is always set; anonymous counter sales use the single walk-in customer (`customers.is_walk_in = 1`) and `orders.is_walk_in` records it.
- **Snapshots**: customer name/phone/email, delivery address, group, price list on the header; product, variant, SKU, unit, conversion factor, prices, discounts and cost on each line.
- **Units**: each line is for one selling unit (`product_variant_unit_id`) with a whole quantity. Two cartons and five cans of the same beer are two lines and are never merged; stock for each is allocated in its own unit.
- **Four status columns**: `status`, `payment_status`, `inventory_status`, `debt_status`.
- **Totals**: `grand_total = items_subtotal − items_discount_total − order_discount_amount + shipping_fee`. Net merchandise revenue of a line is `order_items.net_amount`.
- **Idempotency**: `orders.idempotency_key` is unique.

Details: [order-lifecycle.md](order-lifecycle.md).

### 7.4 Payments

Tables: `payment_methods`, `payments`, `payment_gateway_transactions`, `payment_gateway_callbacks`, `refunds`.

- **One row per attempt.** A failed or expired gateway attempt stays as a row; a retry is a new row. Only `SUCCEEDED` rows count.
- **Partial and mixed payments**: any number of payment rows per order, each with its own method.
- **Direction and purpose**: `IN`/`OUT`; `ORDER_PAYMENT`, `DEBT_REPAYMENT`, `REFUND`.
- **Refunds**: a `refunds` row is the obligation (amount owed back); one or more `OUT` payments fulfil it.
- **Idempotency**: unique `payments.idempotency_key`, unique gateway `merchant_ref`, unique (`gateway`, `payload_hash`) on callbacks.

Details: [payment-lifecycle.md](payment-lifecycle.md).

### 7.5 Credit

Tables: `customer_credit_accounts`, `credit_transactions`, `customer_debts`, `credit_allocations`.

- **Account** per credit customer with a cached balance.
- **Immutable ledger** with a gapless per-account `sequence_no` and `balance_after`.
- **Reversals and adjustments** are ledger rows; `reverses_transaction_id` is unique so a row is reversed once.
- **Open items**: one `customer_debts` row per order sold on credit; `credit_allocations` records which ledger row settled which receivable.

Details: [credit-management.md](credit-management.md).

## 8. Concurrency and integrity

- **Transactions.** Every use case that touches stock, orders, money or debt runs in one database transaction at the default `REPEATABLE READ` level, using locking reads (`SELECT … FOR UPDATE`) for rows it will change. Deadlocks are retried (up to 3 attempts).
- **Global lock order**, to prevent deadlocks: (1) `orders` row, when an existing order is changed; (2) `inventory_stocks` rows of the units involved, ascending `id` (a conversion locks both its units); (3) `inventory_batch_balances` rows of those units, ascending `id`; (4) `customer_credit_accounts` row; (5) `customer_debts` rows, ascending `id`; (6) `document_sequences` row, last and briefly.
- **Overselling** is impossible: allocation reads batches under lock, and the check constraints reject a negative result even if a code path were wrong.
- **Idempotency.** Client-generated keys on order placement, POS checkout and payment recording (`idempotency_keys`, plus unique keys on `orders` and `payments`).
- **Conditional uniqueness** through generated columns: one base price list, one registration-default group, one walk-in customer, one reconciliation basis per variant, one open shift per cashier, one pending group request per customer.
- **Document codes** come from `document_sequences` (type + day). Codes are unique and ordered; gaps are acceptable when a transaction rolls back.
- **Events** that leave the transaction (notifications, cache invalidation, summaries) are dispatched after commit.

## 9. Seed data required by the design

| Table | Rows |
|---|---|
| `warehouses` | The default warehouse. |
| `price_lists` | `RETAIL` (base) and `WHOLESALE`. |
| `customer_groups` | `RETAIL` (registration default → RETAIL list), `WHOLESALE` (→ WHOLESALE list). |
| `customers` | The walk-in customer. |
| `payment_methods` | CASH, BANK_TRANSFER, MOMO, ZALOPAY. |
| `permissions`, `roles`, `role_permissions` | Permission catalogue and the roles Super Admin, Manager, Cashier, Warehouse, Accountant. |
| `admins` | The first super admin. |
| `units` | Common units (cái, chai, lon, gói, lốc, thùng, kg…). |
| `settings`, `notification_templates` | Defaults. |

## 10. Laravel infrastructure tables

Created by the framework's own migrations and not part of the business model.

| Table | Use |
|---|---|
| `sessions` | Database session driver for both guards. |
| `cache`, `cache_locks` | Database cache store and atomic locks (can move to Redis later without code changes). |
| `jobs`, `job_batches`, `failed_jobs` | Database queue for notifications and scheduled work. |

## 11. Coverage of Phase 1 requirements

| Requirements | Represented by |
|---|---|
| CW-01–06, AD-01–03 authentication | `customers`, `admins`, password reset tables, `auth_login_logs`, `sessions` |
| AD-10–11, AD-20–22 managers, RBAC | `admins`, `roles`, `permissions`, `role_permissions`, `admin_roles` |
| CW-70–73, CW-90–91, AD-30–34 customers, groups | `customers`, `customer_addresses`, `customer_groups`, `customer_group_requests`, `customer_group_histories`, `customer_credit_accounts` |
| AD-40–42 categories, brands | `categories` (incl. featured flags), `brands` |
| CW-20–35, AD-50–56 products, variants, attributes | `products`, `product_variants`, `product_variant_units`, `product_barcodes`, `product_images`, `attributes`, `attribute_values`, `product_attributes`, `product_attribute_values`, `product_variant_attribute_values`, `units` |
| AD-60–65 pricing | `price_lists`, `price_list_items`, `customer_groups.default_price_list_id`, `customers.price_list_id`, `product_cost_histories` |
| AD-53, AD-70–75 inventory, packaging units | `inventory_batches`, `inventory_batch_balances`, `inventory_stocks`, `inventory_transactions`, `inventory_reservations`, `order_item_allocations`, `stock_conversions(+items)`, `stock_adjustments(+items)`, `warehouses` |
| AD-80–83 suppliers, purchasing | `suppliers`, `purchase_orders(+items)`, `goods_receipts(+items)` (payables and supplier returns: future) |
| CW-40–44 cart | `carts`, `cart_items` |
| CW-50–55, AD-90–95, CW-80–83 checkout, orders, returns | `orders`, `order_items`, `order_discounts`, `order_status_histories`, `order_returns(+items)`, `idempotency_keys`, `document_sequences` |
| CW-60–65, AD-100–103 payments | `payment_methods`, `payments`, `payment_gateway_transactions`, `payment_gateway_callbacks`, `refunds` |
| AD-110–114, CW-73 credit | `customer_credit_accounts`, `credit_transactions`, `customer_debts`, `credit_allocations` |
| AD-120–123 promotions | `promotions`, `coupons`, `promotion_targets`, `promotion_customer_groups`, `promotion_usages`, `order_discounts` |
| CW-10–15, AD-130–131 slider, banners, content | `sliders`, `banners`, `categories.is_featured`, `pages`, `settings` |
| POS-01–14 | `product_barcodes`, `pos_shifts`, `pos_cash_movements`, `pos_held_bills`, shared order/payment/credit/inventory tables |
| AD-140–155 dashboard, reports | Source tables with stored business dates; `daily_sales_summaries`, `daily_product_sales_summaries` |
| AD-160–163 notifications | `notifications`, `notification_templates`, `notification_logs`, `jobs` |
| AD-170–176 settings, audit | `settings`, `audit_logs` |
| NF-03–06 money, consistency, history, audit | Conventions §3, policies §5, projections §6, concurrency §8 |

Not represented on purpose (outside the approved scope): wishlist, product reviews, newsletter, supplier payables, multiple warehouses, loyalty.

## 12. Outstanding design questions

1. **Confirm the remaining applied recommendations in §2** (D-03 to D-08, D-11 to D-13). D-09 and D-10 are now settled.
2. **Administrative divisions.** Addresses store province and ward as text with optional codes. Should the address form use a fixed list of provinces/wards (needs a reference data set and its maintenance), or free text limited to the store's delivery area?
3. **Document code format.** Proposed: prefix + `yymmdd` + 4-digit daily counter (e.g. `ON-261128-0001`). Is a different format expected on receipts?
4. **Customer login without email.** Phone-only customers cannot use email password reset. Options: require email at registration, or let staff reset passwords. The schema supports both.
5. **Cost inside one batch and unit.** When the same lot receives the same unit at two costs (loose cans bought at 21,000, then a carton of that lot broken at 20,000 per can), that balance carries their weighted average. Cost is still per batch and unit, never a product-wide average. Confirm this is acceptable; the alternative is a separate cost layer per origin, which adds a table and makes conversion and FEFO harder to follow.
6. **Same lot code, different expiry.** A receipt whose lot code already exists for the variant with another expiry date is rejected. Confirm, or allow an automatic suffixed batch.
7. **Partial return of a pack.** A carton sold as a carton can only be returned as a carton. Should returning some loose cans of a sold carton be refused, or handled by a manual refund plus a stock adjustment?
8. **Who may convert at the till.** Conversion is a separate permission (`inventory.convert`). Should cashiers have it by default, or only warehouse staff and managers?
9. **Online shortage in one unit.** The storefront shows a unit as out of stock even when another unit has stock, until staff convert. Confirm this is preferred over accepting the order and converting during picking.
10. **Product in several categories.** The design gives a product one category. A pivot table can be added if multi-category listing is required.
