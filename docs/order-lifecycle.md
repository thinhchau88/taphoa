# Order Lifecycle

How an order is created and moves through its states, and exactly what is written at each step.

**Revised in the Phase 2 correction:** order lines keep the selling unit chosen by the buyer, and stock is allocated in that unit only (§3.1). Business rules: [business-rules.md](business-rules.md) §7–9, §13, §17. Diagrams: [business-workflows.md](business-workflows.md) §2–3, [architecture-diagrams/](architecture-diagrams/).

## 1. Four status dimensions

Stored in four columns of `orders`; none is derived from another.

| Column | Values | Written by |
|---|---|---|
| `status` | PENDING, CONFIRMED, PROCESSING, READY, SHIPPING, COMPLETED, CANCELLED | Order |
| `payment_status` | UNPAID, PARTIALLY_PAID, PAID, PARTIALLY_REFUNDED, REFUNDED | Order, when Payment or Credit report money through the order port |
| `inventory_status` | NOT_ALLOCATED, RESERVED, ISSUED, RELEASED, PARTIALLY_RETURNED, RETURNED | Order, when Inventory operations succeed |
| `debt_status` | NONE, OUTSTANDING, SETTLED, WRITTEN_OFF | Order, when Credit reports through the order port |

Valid combinations on creation:

| Channel | `status` | `inventory_status` | `payment_status` | `debt_status` |
|---|---|---|---|---|
| ONLINE | PENDING | RESERVED | UNPAID | NONE |
| POS | COMPLETED | ISSUED | PAID or PARTIALLY_PAID | NONE or OUTSTANDING |

## 2. Before an order exists

| Draft | Table | Holds stock? | Holds prices? |
|---|---|---|---|
| Online cart | `carts`, `cart_items` | No | No — recalculated on every view |
| Parked POS bill | `pos_held_bills` | No | No |
| Active POS bill | Browser state only | No | No |

Drafts are quoted by the Sales engine (read-only): Pricing → Promotion → availability check. A quote is never trusted when the order is placed; everything is recalculated.

## 3. Placing a sale — the single write path

Both channels call the same use case, `Sales::placeSale`, with a channel-neutral request (buyer, lines of selling unit + quantity, fulfilment, discounts requested, payments tendered, idempotency key). It runs as one transaction:

| # | Step | Tables written |
|---|---|---|
| 1 | Idempotency: return the existing order if the key was already completed | `idempotency_keys` |
| 2 | Load buyer, group, price list; validate account status | — |
| 3 | Validate lines: selling unit active and sellable in the channel; quantity a whole number > 0. Lines with different units of the same product stay separate | — |
| 4 | Resolve prices per line (list, tier, fallback); fail if a line has no price | — |
| 5 | Apply promotions and manual discounts in fixed order: line campaigns → manual line discounts → coupon/order discount → shipping → free shipping. Check limits, permissions and floor price | — |
| 6 | Compute totals; allocate the order discount to lines | — |
| 7 | Lock the stock rows of the units on the order; FEFO-select balances **of each line's own unit**. ONLINE: reserve. POS: issue. Fails if a unit is short, even when other units of the product have stock | `inventory_stocks`, `inventory_batch_balances`, `inventory_transactions`, `inventory_reservations` or `order_item_allocations` |
| 8 | Insert the order with snapshots and its lines | `orders`, `order_items`, `order_discounts`, `order_status_histories`, `document_sequences` |
| 9 | Record promotion usage | `promotion_usages`, counters |
| 10 | Payments. ONLINE gateway: create a PENDING payment. POS: post each tendered payment as SUCCEEDED | `payments`, `payment_gateway_transactions` |
| 11 | POS only: set cost, revenue date; post debt for an unpaid remainder | `orders`, `order_items`, `credit_transactions`, `customer_debts`, `customer_credit_accounts` |
| 12 | Clear the cart or parked bill; complete the idempotency key | `carts`, `cart_items`, `pos_held_bills`, `idempotency_keys` |

If any step fails, nothing is saved and the caller receives a typed error (price changed, insufficient stock in the requested unit of a named line together with the stock available in other units, coupon invalid, credit not allowed, permission missing).

After commit: `OrderPlaced`; for POS also `OrderCompleted`, and `OrderPaid` if fully paid, `DebtPosted` if applicable.

### 3.1 Units on order lines

- The buyer (storefront) or cashier (POS) chooses one of the product's active selling units. Scanning a barcode selects the unit that barcode belongs to.
- Each unit has its own price; the Pricing module resolves the price for the selected unit, and quantity tiers count that unit.
- The order line snapshots the unit (`product_variant_unit_id`, `unit_name`), its `conversion_factor` at the time, the whole `quantity`, the unit price and, after issue, the cost.
- Lines with different units are never merged. In a cart, adding the same unit again increases that line; adding another unit creates another line.
- Stock is reserved and issued in the line's unit. A carton line never consumes loose cans and a can line never opens a carton.
- If the requested unit is short while the same product has stock in another unit, the sale stops with a message that says so. An authorised user performs an explicit stock conversion (see [inventory-lifecycle.md](inventory-lifecycle.md) §9), then the line is retried. The conversion is its own document; the order does not change.

**Example — a carton line and a can line in the same order**

| Line | Product | Unit | Factor | Quantity | Unit price | Line total |
|---|---|---|---:|---:|---:|---:|
| 1 | Tiger Beer 330 ml | CARTON | 24 | 2 | 560,000 | 1,120,000 |
| 2 | Tiger Beer 330 ml | CAN | 1 | 5 | 25,000 | 125,000 |

Line 1 is allocated from carton balances (earliest-expiring batch first), line 2 from can balances. Each line gets its own cost from the batches and unit it was issued from. If only 1 carton were in stock, the order would fail on line 1 with "CARTON: 1 available; other units: 60 CAN" — it would not be completed with 1 carton plus 24 cans.

### Channel-specific preconditions

| Rule | ONLINE | POS |
|---|---|---|
| Buyer | Logged-in customer | Selected customer or the walk-in customer |
| Fulfilment | DELIVERY (address required) or PICKUP | COUNTER |
| Payment at placement | One arrangement: COD, BANK_TRANSFER, MOMO, ZALOPAY or CREDIT | One or more payments; remainder to credit |
| Unpaid remainder | Allowed (settled later) | Only on credit, for an identified credit-enabled customer |
| Walk-in on credit | Not applicable | Forbidden |
| Manual discount | Not available | Permission `pos.discount`, within the configured maximum |
| Open shift | Not applicable | Required when shifts are enabled |

## 4. Online order transitions

| From → To | Trigger and actor | Preconditions | Effects (one transaction) |
|---|---|---|---|
| PENDING → CONFIRMED | Staff, `order.confirm` | For gateway arrangements: `payment_status = PAID`. Others: none | `confirmed_at`; history row |
| CONFIRMED → PROCESSING | Staff, `order.process` | — | History row. Picking list shows the reserved batches |
| PROCESSING → READY | Staff, `order.process` | — | History row |
| READY → SHIPPING | Staff, `order.ship` | Fulfilment DELIVERY | **Issue stock**: reservations → `CONSUMED`, allocations created with batch cost, `SALE_ISSUE` transactions, `inventory_status = ISSUED`, `order_items.cost_total`, `orders.cost_total`, `shipped_at` |
| SHIPPING → COMPLETED | Staff, `order.complete` | — | `completed_at`, `revenue_date`; COD cash recorded if collected; **debt posted** if the arrangement is credit; history row |
| READY → COMPLETED | Staff, `order.complete` | Fulfilment PICKUP | Issue stock (as above) and complete in the same transaction |
| any before COMPLETED → CANCELLED | See §6 | See §6 | See §6 |

Rules:

- Forward skipping is allowed for staff (e.g. CONFIRMED → SHIPPING); the skipped effects (stock issue) still run. Moving backward is never allowed.
- Each transition locks the order row first and re-reads its status, so two staff members cannot apply conflicting transitions.
- Every transition inserts `order_status_histories` and, after commit, fires `OrderStatusChanged`.
- Unpaid remainder at completion: if the arrangement is CREDIT it becomes debt. If it is COD and the cash was not recorded, the order completes as `UNPAID`/`PARTIALLY_PAID` with `debt_status = NONE` and appears in the "unpaid completed orders" list; staff then either record the cash or, with `credit.convert_order`, convert it to debt.

## 5. Automatic transitions

| Job | Schedule | Action |
|---|---|---|
| Expire unpaid gateway orders | every minute | Orders `PENDING` with a gateway arrangement, `payment_status = UNPAID` and `payment_expires_at < now` → cancel (reason "payment timeout"), release stock, expire the pending payment |
| Purge guest carts | daily | Delete carts past `expires_at` |

A gateway callback that arrives after the order was auto-cancelled does not revive it: the payment is posted, the order stays cancelled, and a refund obligation is created for review.

## 6. Cancellation

| Order state | Who | Stock | Money | Other |
|---|---|---|---|---|
| PENDING | Customer (own order) or staff `order.cancel` | Reservations → `RELEASED`; `RELEASE` transactions; `inventory_status = RELEASED` | If money was received: `refunds` row (CANCELLATION) for `paid_amount − refunded_amount`; pending payments → CANCELLED | Promotion usage → REVERTED |
| CONFIRMED, PROCESSING, READY | Staff `order.cancel` | Same as above | Same | Same |
| SHIPPING (failed delivery) | Staff `order.cancel_shipped` | Staff confirms per line what came back sellable. Sellable → `RETURN_IN` to the original batch and unit with the cost that was issued; unsellable → no restock, cost recorded as loss through a stock adjustment document. `inventory_status = RETURNED` | Same | Same; `cost_total` is cleared for restocked goods |
| COMPLETED | Not cancellable | — | — | Use a return (§7) |

All of it is one transaction with a mandatory reason, `cancelled_at`, `cancelled_by_type/id`, a history row, and is idempotent: cancelling a cancelled order does nothing. No revenue, COGS or debt ever results from a cancelled order.

## 7. Returns

Returns apply only to `COMPLETED` orders and never change `orders.status`.

| Step | Detail |
|---|---|
| Create | Staff `order.return.create`. Lines: order line, whole quantity **in the unit that was sold**, condition (SELLABLE / DAMAGED), reason. Validations: within the return window, product returnable, quantity ≤ sold − already returned |
| Value | Per line `unit_refund_amount = net_amount ÷ quantity` of the original line; `goods_amount = Σ` |
| Complete | Staff `order.return.complete`, one transaction |
| Stock | SELLABLE: `RETURN_IN` into the original batch and unit balances (most recent allocation first) with the matching share of the issued cost; `order_item_allocations.returned_quantity` and `returned_cost_amount` updated; `cost_reversed_amount` accumulated. DAMAGED: no restock; cost goes to `loss_amount` |
| Debt | If the order has an open receivable: `RETURN_CREDIT` for `min(goods_amount, outstanding)` |
| Money | Remainder → `refunds` row (RETURN); paid out later as an `OUT` payment |
| Order | `order_items.returned_quantity/returned_amount`, `orders.returned_amount`, `inventory_status` → PARTIALLY_RETURNED or RETURNED, `payment_status` recomputed |
| Accounting | `return_date = today`; revenue and COGS of that day are reduced |

A POS same-day void is a full return with all lines SELLABLE, restricted by `pos.void`.

## 8. Edits after placement

Order lines, prices and totals are immutable. Allowed edits: `internal_note`, and — while `PENDING` or `CONFIRMED` — the delivery address and receiver. Changing items means cancelling and placing a new order. (An in-place "edit items" feature that re-runs pricing and allocation atomically is a later extension.)

## 9. Events

| Event | Fired when | Typical listeners |
|---|---|---|
| `OrderPlaced` | Order committed | Customer confirmation email; admin in-app notification (online) |
| `OrderStatusChanged` | Any transition | Customer status email; cache/dashboard refresh |
| `OrderCompleted` | Hand-over | Daily summaries; low-stock check |
| `OrderCancelled` | Cancellation | Customer email; admin notification |
| `OrderPaid` | `payment_status` becomes PAID | **Admin notification by Zalo and email**; in-app |
| `OrderReturnCompleted` | Return completed | Daily summaries; admin notification |

All are dispatched after commit; listeners are queued and can fail without affecting the order.

## 10. Permissions

`order.view`, `order.create`, `order.confirm`, `order.process`, `order.ship`, `order.complete`, `order.cancel`, `order.cancel_shipped`, `order.edit_delivery`, `order.print`, `order.export`, `order.return.create`, `order.return.complete`, `pos.sell`, `pos.discount`, `pos.void`, `pos.sell_below_floor`.
