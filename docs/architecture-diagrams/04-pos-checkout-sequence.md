# POS Checkout

A counter sale: priced, stock issued, order completed, payments posted and any remainder put on credit — in one transaction.

```mermaid
sequenceDiagram
    autonumber
    actor Ca as Cashier
    participant Po as POS controller
    participant Sa as Sales engine
    participant Pr as Pricing
    participant Pm as Promotion
    participant In as Inventory
    participant Or as Order
    participant Py as Payment
    participant Cr as Credit
    participant DB as MySQL
    participant Q as Queue

    Ca->>Po: Scan barcode (selects product and unit)
    Po->>Sa: quote(bill lines, customer)
    Sa-->>Po: prices per unit, discounts, totals, per-unit stock warnings
    Po-->>Ca: Updated bill

    Ca->>Po: Checkout (payments, idempotency key)
    Po->>Sa: placeSale(request, channel POS)
    Sa->>DB: BEGIN
    Sa->>Pr: resolve(lines, buyer, now)
    Sa->>Pm: calculate(lines, buyer, POS, coupon, manual discounts)
    Sa->>Sa: check discount permission, limit and floor price
    Sa->>Sa: remainder = total - payments
    alt remainder > 0 and customer not credit-enabled
        Sa->>DB: ROLLBACK
        Sa-->>Po: error - full payment required
    else allowed
        Sa->>In: allocateAndIssue(order ref, lines by selling unit)
        In->>DB: lock unit stock rows and balances, allocations, SALE_ISSUE
        In-->>Sa: batches, units and costs
        Sa->>Or: create(order COMPLETED / ISSUED, snapshots, cost, revenue date)
        loop each tendered payment
            Sa->>Py: recordReceived(order, method, amount, shift)
            Py->>Or: applyPayment (OrderPaymentPort)
        end
        opt remainder > 0
            Sa->>Cr: postOrderCharge(order, customer, remainder)
            Cr->>DB: lock account, ledger row, receivable
            Cr->>Or: markDebtPosted (OrderDebtPort)
        end
        Sa->>DB: COMMIT
        Sa-->>Po: OrderData, change due, receipt data
        Po-->>Ca: Print receipt
        Sa--)Q: OrderPlaced, OrderCompleted, OrderPaid or DebtPosted
    end
```

Notes:

- Quotes while scanning are read-only and hold no stock; the authoritative check is the allocation inside checkout.
- Lock order inside the transaction: unit stock rows (by id) → unit balances → credit account → document sequence.
- If a unit on the bill is short, allocation fails and the whole checkout rolls back with a message listing the product's stock in other units. The cashier (with `inventory.convert`) or a supervisor posts a stock conversion — a separate transaction and document, see [08-stock-conversion-sequence.md](08-stock-conversion-sequence.md) — and then repeats the checkout. The sale never converts stock by itself.
- A walk-in sale always has remainder 0.
- Target server time for the checkout request is well under one second for a typical basket, since it touches a handful of indexed rows per line.
