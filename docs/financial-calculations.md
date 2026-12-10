# Financial Calculations

Definitions of every financial figure the system reports, with the tables they are read from. The guiding rule: **what was sold, what was collected and what is owed are three different things**, each with its own source, and they are never mixed.

| Question | Figure | Source of truth | Date used |
|---|---|---|---|
| How much did we sell? | Revenue | `orders`, `order_items`, `order_returns` | `orders.revenue_date`, `order_returns.return_date` |
| What did the goods cost? | COGS | `order_item_allocations`, `order_return_items` | same as revenue |
| How much money came in? | Collected amount | `payments` | `payments.business_date` |
| How much are we owed? | Receivables | `credit_transactions`, `customer_debts` | as of a date |
| How much money went back? | Refunds | `payments` (direction OUT) | `payments.business_date` |

## 1. Rounding and precision

- Currency VND, precision 0: every stored amount is a whole number of đồng (columns are `DECIMAL(15,2)` with `.00`).
- Rounding is half-up and is done once, by the shared Money helper, at the point a value is stored.
- Percentage discount on a line: `round(line_subtotal × percent / 100)`.
- An order-level discount is spread over lines in proportion to `line_total`, using the largest-remainder method so that `Σ allocated_order_discount = order_discount_amount` exactly.
- Allocation cost: taken from the batch's unit balance as `round(total_cost × quantity ÷ on_hand_quantity)`, with the last unit on hand taking the remainder, so a balance's cost is consumed exactly. Line and order cost are sums of these amounts.
- Quantities are whole numbers; that has no bearing on money precision. Unit costs keep four decimals for display (`DECIMAL(15,4)`), amounts are whole đồng.
- All arithmetic uses decimal strings/integers in PHP, never floating point.

## 2. Order amounts

Per line (`order_items`):

```
line_subtotal            = quantity × unit_price
line_total               = line_subtotal − discount_amount
net_amount               = line_total − allocated_order_discount
```

Per order (`orders`):

```
items_subtotal           = Σ line_subtotal
items_discount_total     = Σ discount_amount
grand_total              = items_subtotal − items_discount_total − order_discount_amount + shipping_fee
merchandise net          = Σ net_amount = grand_total − shipping_fee
```

A free-shipping promotion reduces `shipping_fee` itself and is recorded in `order_discounts` with source `FREE_SHIPPING`; it is not part of `order_discount_amount`.

## 3. Revenue

**Recognition.** Revenue is recognised when goods are handed over: POS at checkout, online when the order reaches `COMPLETED`. At that moment `orders.revenue_date` is set. Payment has no influence on revenue. Cancelled orders never get a revenue date.

For a period *P*:

| Figure | Formula |
|---|---|
| Gross sales | `Σ orders.items_subtotal` where `revenue_date ∈ P` |
| Discounts | `Σ (items_discount_total + order_discount_amount)` where `revenue_date ∈ P` |
| Sales returns | `Σ order_returns.goods_amount` where `status = COMPLETED` and `return_date ∈ P` |
| **Net revenue** | Gross sales − Discounts − Sales returns |
| Shipping income | `Σ orders.shipping_fee` where `revenue_date ∈ P` (shown separately; not product revenue) |

Returns reduce revenue in the period of the return, not in the period of the original sale, so closed periods do not change.

Breakdowns by product, category, brand, channel, cashier and customer group use `order_items.net_amount` (which already contains the line's share of order discounts) joined to the snapshot columns.

## 4. Cost of goods sold

**Method.** Actual batch cost under FEFO, per packaging unit. Each issued quantity takes its cost from the balance of the batch **and unit** it physically came from (`inventory_batch_balances.total_cost`), and that amount is stored on `order_item_allocations.cost_amount`. A carton sold is costed from carton stock; a can sold is costed from can stock.

Average cost (`inventory_stocks.average_unit_cost`) is shown for information only and is never used for COGS or gross profit.

| Figure | Formula |
|---|---|
| COGS of a line | `Σ order_item_allocations.cost_amount` of the line = `order_items.cost_total` |
| COGS of an order | `orders.cost_total` |
| COGS reversed by returns | `Σ order_returns.cost_reversed_amount` where `return_date ∈ P` (restocked goods only) |
| **COGS of period P** | `Σ orders.cost_total` where `revenue_date ∈ P` − COGS reversed by returns in P |

COGS is recognised on the same date as the revenue it belongs to. For an online order, stock is issued at shipping but the cost is reported at completion; an order that is shipped and then cancelled (failed delivery) never reaches a revenue date, and its goods return to stock at their original cost, so nothing reaches the profit report.

Goods that come back unsellable are **not** reversed out of COGS; their cost is reported as `order_returns.loss_amount` (inventory loss).

## 5. Gross profit

```
Gross profit   = Net revenue − COGS
Gross margin % = Gross profit ÷ Net revenue
```

Available per line, order, product, category, brand, channel, cashier, customer group and period, always from the order snapshots.

Reported **separately**, not inside gross profit:

| Item | Source |
|---|---|
| Shipping income | `orders.shipping_fee` |
| Inventory losses (expiry, damage, stock-take, unsellable returns) | `stock_adjustments.total_cost_impact` (negative values), `order_returns.loss_amount` |
| Bad debt (write-offs) | `credit_transactions` of type `WRITE_OFF` |

## 6. Collected amount

Money actually received, by the day it was received, regardless of when the sale happened.

| Figure | Formula (`payments.status = SUCCEEDED`, `business_date ∈ P`) |
|---|---|
| Collected from sales | `Σ amount` where `direction = IN` and `purpose = ORDER_PAYMENT` |
| Collected from debt | `Σ amount` where `direction = IN` and `purpose = DEBT_REPAYMENT` |
| Refunds paid | `Σ amount` where `direction = OUT` |
| **Net cash collected** | Collected from sales + Collected from debt − Refunds paid |

Each can be split by payment method (`payment_method_id`), cashier and shift.

**Debt collection is not revenue.** The sale behind a repayment was already counted as revenue on its `revenue_date`. A repayment only converts a receivable into cash. The two purposes are separate values of `payments.purpose` precisely so no report can add them to sales by accident.

**Advance payments.** Money received for an online order that is not yet completed (gateway or transfer prepayment) is cash collected but not yet revenue. Until completion it is a customer advance; if the order is cancelled it becomes a refund obligation (`refunds`).

## 7. Outstanding receivables

Two different unpaid situations exist and are reported separately.

**a) Customer debt (receivables)** — goods handed over on credit terms.

| Figure | Formula |
|---|---|
| Debt of a customer | `customer_credit_accounts.balance` = `Σ credit_transactions.amount` of the account |
| Total receivables | `Σ customer_credit_accounts.balance` = `Σ customer_debts.outstanding_amount` where `status = OPEN` |
| Receivables as of a past date | `Σ credit_transactions.amount` where `business_date ≤ date` |
| Ageing | `customer_debts.outstanding_amount` grouped by days since `opened_at`: 0–30, 31–60, 61–90, over 90 |
| New debt in P | `Σ amount` of `ORDER_CHARGE` rows with `business_date ∈ P` |
| Debt reduced in P | `−Σ amount` of `PAYMENT`, `RETURN_CREDIT`, `WRITE_OFF`, `ADJUSTMENT_DECREASE` rows, each shown on its own line |

**b) Unpaid orders in progress** — orders not yet completed, or completed cash-on-delivery orders whose cash has not been recorded. This is `grand_total − (paid_amount − refunded_amount)` of orders with `debt_status = NONE` and `status ≠ CANCELLED`. It is an operational to-do list, not customer debt.

## 8. Payment status of an order

```
net_paid   = paid_amount − refunded_amount
amount_due = grand_total − returned_amount
```

| `payment_status` | Condition |
|---|---|
| `UNPAID` | `paid_amount = 0` |
| `PARTIALLY_PAID` | `0 < net_paid < amount_due`, nothing refunded |
| `PAID` | `net_paid ≥ amount_due`, nothing refunded |
| `PARTIALLY_REFUNDED` | `refunded_amount > 0` and `net_paid > 0` |
| `REFUNDED` | `refunded_amount > 0` and `net_paid = 0` |

`paid_amount` counts direct order payments **and** debt repayments allocated to the order's receivable, because both are real money received for that order. An amount written off is not paid: the order stays `PARTIALLY_PAID`/`UNPAID` with `debt_status = WRITTEN_OFF`.

## 9. Refunds

| Figure | Formula |
|---|---|
| Refunds owed | `Σ (refunds.amount − refunds.refunded_amount)` where `status = PENDING` |
| Refunds paid in P | `Σ payments.amount` where `direction = OUT`, `status = SUCCEEDED`, `business_date ∈ P` |
| Refunds by cause | group by `refunds.reason_type` (CANCELLATION, RETURN, OVERPAYMENT) |

A return of goods sold on credit reduces the receivable first (`RETURN_CREDIT`), and only the remainder becomes a money refund. So `order_returns.goods_amount = credit_reduction_amount + refund_amount`.

## 10. Inventory value

```
Stock value = Σ inventory_batch_balances.total_cost          (per unit, batch, variant or in total)
```

Movements in a period are valued from `inventory_transactions.cost_change` grouped by `type`: receipts, sales issues, returns in, adjustments, write-offs. Conversions (`CONVERT_OUT` + `CONVERT_IN`) always net to zero and therefore never change stock value.

### Conversion and cost

Converting stock between units is not a financial event. The cost taken out of the source unit's balance is added, to the đồng, to the target unit's balance in the same batch:

| Batch B1 | CARTON | CAN | Batch cost |
|---|---:|---:|---:|
| Before | 2 units, 960,000 | 10 units, 210,000 | 1,170,000 |
| Convert 1 carton → 24 cans | −1, −480,000 | +24, +480,000 | 0 |
| After | 1 unit, 480,000 | 34 units, 690,000 | 1,170,000 |

No revenue, no COGS and no gain or loss is recorded. The cost reaches COGS later, when the cans are actually sold. If a cost does not divide evenly (a 500,000 carton into 24 cans), the cans are issued at 20,833 or 20,834 each and the 24 issues total exactly 500,000.

## 11. POS shift cash

```
expected_cash = opening_float
              + Σ cash payments IN of the shift
              − Σ cash payments OUT of the shift
              + Σ pos_cash_movements PAY_IN − Σ PAY_OUT
cash_difference = counted_cash_amount − expected_cash
```

Change given to customers is already excluded because a cash payment stores the amount applied to the order, with `tendered_amount` and `change_amount` kept only as information.

## 12. Worked example

A wholesale customer buys 10 cases at 240,000 ₫, with a 100,000 ₫ coupon, delivered for a 30,000 ₫ fee, paying 1,000,000 ₫ by transfer and the rest on credit. Each case came from a batch costing 200,000 ₫ per case.

| Step | Figures |
|---|---|
| Order | `items_subtotal` 2,400,000; `order_discount_amount` 100,000; `shipping_fee` 30,000; `grand_total` 2,330,000 |
| Payment | 1 payment IN, ORDER_PAYMENT, 1,000,000 → `paid_amount` 1,000,000, `PARTIALLY_PAID` |
| Completion | `revenue_date` set. Net revenue 2,300,000; shipping income 30,000; COGS 2,000,000; gross profit 300,000 |
| Debt | `ORDER_CHARGE` +1,330,000; receivable opened for 1,330,000; `debt_status` OUTSTANDING |
| Report for that day | Net revenue 2,300,000 · Collected from sales 1,000,000 · New debt 1,330,000 |
| Ten days later the customer pays 1,330,000 in cash | Payment IN, DEBT_REPAYMENT; ledger `PAYMENT` −1,330,000; receivable SETTLED; order `paid_amount` 2,330,000, `PAID` |
| Report for that later day | Net revenue 0 · Collected from debt 1,330,000 · Receivables −1,330,000 |

Revenue appears once, on the day of the sale. The later cash appears only as collection.

### Example with two units in one order

Tiger Beer is stocked as cartons and cans. Stock: batch B1 (expires 31/03/2027) has 1 carton costing 480,000 and 5 cans costing 105,000; batch B2 (expires 30/06/2027) has 3 cartons costing 1,410,000 and 40 cans costing 800,000. A customer buys 2 cartons at 560,000 and 8 cans at 25,000.

| Order line | Batches issued (FEFO within the unit) | Revenue | COGS | Gross profit |
|---|---|---:|---:|---:|
| 2 CARTON | 1 from B1 (480,000) + 1 from B2 (470,000) | 1,120,000 | 950,000 | 170,000 |
| 8 CAN | 5 from B1 (105,000) + 3 from B2 (60,000) | 200,000 | 165,000 | 35,000 |
| **Order** | | **1,320,000** | **1,115,000** | **205,000** |

Each line is costed from the stock of its own unit. The margin per carton and per can can be reported separately, and the two can also be added up per product through `basis_quantity`.

## 13. Consistency checks

A scheduled reconciliation verifies, and reports any difference:

1. `inventory_batch_balances` quantities and `total_cost` = sums of `inventory_transactions`; `inventory_stocks` = sums of balances per unit; every conversion line nets to zero in basis quantity and in cost.
2. `orders.paid_amount` = succeeded IN order payments + repayment allocations to the order's receivable; `refunded_amount` = succeeded OUT payments.
3. `customer_credit_accounts.balance` = `Σ credit_transactions.amount` = `Σ` open `customer_debts.outstanding_amount`.
4. `orders.cost_total` = `Σ order_item_allocations.cost_amount`.
5. `orders.grand_total` matches the formula in §2 and `Σ allocated_order_discount = order_discount_amount`.
6. Summary tables equal a fresh aggregation of their sources.
