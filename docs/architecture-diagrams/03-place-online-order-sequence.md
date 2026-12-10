# Place Online Order

The checkout transaction. Everything between BEGIN and COMMIT succeeds or fails together. Step detail: [../order-lifecycle.md](../order-lifecycle.md) §3.

```mermaid
sequenceDiagram
    autonumber
    actor Cu as Customer
    participant Co as Checkout controller
    participant Ca as Cart
    participant Sa as Sales engine
    participant Cs as Customer
    participant Pd as Product
    participant Pr as Pricing
    participant Pm as Promotion
    participant In as Inventory
    participant Or as Order
    participant Py as Payment
    participant DB as MySQL
    participant Q as Queue

    Cu->>Co: Place order (idempotency key)
    Co->>Ca: toSaleRequest()
    Ca-->>Co: lines, coupon code
    Co->>Sa: placeSale(request)
    Sa->>DB: BEGIN
    Sa->>DB: idempotency key - insert or return existing order
    Sa->>Cs: buyerProfile(customerId)
    Cs-->>Sa: group, price list, credit flag
    Sa->>Pd: describeUnits(unit ids)
    Pd-->>Sa: names, SKU, conversion, rules
    Sa->>Pr: resolve(lines, buyer, now)
    Pr-->>Sa: unit prices + explanation
    Sa->>Pm: calculate(priced lines, buyer, ONLINE, coupon)
    Pm-->>Sa: line, order and shipping discounts
    Sa->>Sa: totals, allocate order discount
    Sa->>In: reserve(order ref, lines by selling unit)
    In->>DB: lock unit stock rows, lock balances of each unit FEFO
    alt a unit is short
        In-->>Sa: InsufficientUnitStock(unit, available, stock in other units)
        Sa->>DB: ROLLBACK
        Sa-->>Co: error
        Co-->>Cu: Back to cart with message
    else stock available
        In->>DB: reservations, RESERVE transactions, totals
        In-->>Sa: reserved batches per unit
        Sa->>Or: create(order draft with snapshots)
        Or->>DB: order PENDING / RESERVED / UNPAID, items, discounts, history
        Sa->>Pm: recordUsage(order)
        opt gateway arrangement
            Sa->>Py: startGatewayPayment(order)
            Py->>DB: payment PENDING, gateway transaction
        end
        Sa->>Ca: clear cart
        Sa->>DB: COMMIT
        Sa-->>Co: OrderData, pay URL if any
        Sa--)Q: OrderPlaced (after commit)
        Co-->>Cu: Confirmation page or redirect to gateway
        Q--)Cu: Confirmation email
    end
```

Notes:

- The gateway HTTP request (create payment at MoMo/ZaloPay) is sent **after** the commit, so a slow provider never holds database locks. The payment row and its `merchant_ref` already exist; the response only adds the pay URL.
- A repeated submit with the same idempotency key returns the first order without running the steps again.
- Stock is reserved in the unit of each line. A carton line is never served from loose cans; if cartons are short the order fails and staff must convert stock explicitly before it can be placed.
- Price or availability that changed since the cart was shown is reported as an error and the customer returns to the cart with fresh figures; the order is not silently placed at a different total.
