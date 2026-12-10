# Business Workflows

Diagrams are Mermaid and render in GitHub, GitLab and VS Code (with a Mermaid preview extension). Rules referenced as `BR-…` are in [business-rules.md](business-rules.md). Flows that depend on open decisions follow the recommended option.

## 1. System context

```mermaid
flowchart LR
    guest([Guest])
    cust([Customer<br/>retail / wholesale])
    cashier([Cashier])
    staff([Manager / staff])
    owner([Super admin])

    subgraph SYS[Grocery E-commerce and POS System]
        web[Customer website]
        pos[POS]
        adm[Administration]
        core[Shared core:<br/>Pricing, Sales, Order,<br/>Inventory, Payment, Credit]
        db[(MySQL 8)]
        q[Queue and scheduler]
    end

    momo[[MoMo]]
    zalopay[[ZaloPay]]
    bank[[Bank transfer / VietQR]]
    zalo[[Zalo OA / ZNS]]
    mail[[SMTP email]]
    printer[[Receipt printer]]
    scanner[[Barcode scanner]]

    guest --> web
    cust --> web
    cashier --> pos
    staff --> adm
    owner --> adm
    scanner --> pos
    pos --> printer

    web --> core
    pos --> core
    adm --> core
    core --> db
    core --> q

    core <--> momo
    core <--> zalopay
    cust -. transfers money .-> bank
    staff -. checks statement .-> bank
    q --> zalo
    q --> mail
    zalo -. notifies .-> owner
    mail -. notifies .-> owner
    mail -. order emails .-> cust
```

## 2. Customer order workflow (online)

### 2.1 From cart to completion

```mermaid
flowchart TD
    A[Browse / search products] --> B[Add to cart]
    B --> C[View cart<br/>prices recalculated for the customer]
    C --> D{Logged in?}
    D -- No --> E[Log in or register] --> C
    D -- Yes --> F[Checkout: delivery method,<br/>address, note, coupon]
    F --> G[Choose payment:<br/>COD, bank transfer, MoMo, ZaloPay,<br/>or credit if enabled]
    G --> H[Place order]
    H --> I{{One transaction:<br/>re-price, apply promotions,<br/>FEFO reserve stock,<br/>create order with snapshots}}
    I -- Stock or price changed --> C
    I -- OK --> J[Order PENDING<br/>stock RESERVED]
    J --> K{Payment method}
    K -- MoMo / ZaloPay --> L[Redirect to gateway]
    L -- Paid in time --> M[Payment SUCCEEDED<br/>notify admin]
    L -- Not paid in time --> X[Auto-cancel<br/>release stock]
    K -- Bank transfer --> N[Show QR and transfer content<br/>staff confirms receipt]
    K -- COD / credit --> O[Wait for store]
    M --> P[Staff confirms order]
    N --> P
    O --> P
    P --> Q[PROCESSING: pick by allocated batches, pack]
    Q --> R[READY]
    R -- Delivery --> S[SHIPPING<br/>stock ISSUED]
    R -- Pick-up --> T
    S -- Delivered --> T[COMPLETED<br/>revenue and COGS recognised]
    S -- Delivery failed --> Y[Cancel: goods return to stock or are written off]
    T --> U{Unpaid amount?}
    U -- No --> V([Done])
    U -- On credit --> W[Post debt to customer ledger]
    U -- COD collected --> Z[Record cash payment] --> V
    W --> V
```

### 2.2 Order status machine

```mermaid
stateDiagram-v2
    [*] --> PENDING: order placed (online)
    [*] --> COMPLETED: POS checkout
    PENDING --> CONFIRMED: staff confirms
    CONFIRMED --> PROCESSING: picking starts
    PROCESSING --> READY: packed
    READY --> SHIPPING: handed to delivery
    READY --> COMPLETED: picked up by customer
    SHIPPING --> COMPLETED: delivered
    PENDING --> CANCELLED: customer or staff or payment timeout
    CONFIRMED --> CANCELLED: staff
    PROCESSING --> CANCELLED: staff
    READY --> CANCELLED: staff
    SHIPPING --> CANCELLED: delivery failed
    COMPLETED --> [*]
    CANCELLED --> [*]
    note right of COMPLETED
        Returns are separate documents;
        they do not change order status.
    end note
```

## 3. POS workflow

```mermaid
flowchart TD
    A[Cashier logs in<br/>opens shift] --> B[New bill<br/>customer = walk-in]
    B --> C[Scan barcode or search product]
    C --> D[Line added, price resolved<br/>for the current customer]
    D --> E{More items?}
    E -- Yes --> C
    E -- No --> F{Identify customer?}
    F -- Search / quick-create --> G[Customer selected<br/>cart repriced by group price list]
    F -- No --> H
    G --> H[Optional: discount or coupon<br/>permission and limit checked]
    H --> I[Payment dialog]
    I --> J[Enter payments:<br/>cash, transfer, MoMo, ZaloPay, mixed]
    J --> K{Fully paid?}
    K -- Yes --> N
    K -- No --> L{Identified customer<br/>with credit enabled?}
    L -- No --> J
    L -- Yes --> M[Remainder goes to customer debt]
    M --> N{{One transaction:<br/>FEFO allocate and issue stock,<br/>create order COMPLETED,<br/>post payments, post debt}}
    N -- Insufficient stock --> O[Show shortage<br/>adjust quantity] --> D
    N -- OK --> P[Print receipt<br/>show change due]
    P --> Q([Next customer])
    B -. hold bill .-> R[Parked bill<br/>no stock held] -. resume .-> D
```

## 4. Payment workflow

### 4.1 Processing a payment

```mermaid
flowchart TD
    A[Amount due on an order] --> B{Method}
    B -- Cash --> C[Cashier or staff records cash]
    B -- Bank transfer --> D[Customer transfers with order code<br/>staff checks statement and confirms]
    B -- MoMo / ZaloPay --> E[Create payment PENDING<br/>send signed request to gateway]
    E --> F[Customer pays in the gateway]
    F --> G[Gateway calls back - IPN]
    G --> H{Signature valid,<br/>reference known,<br/>amount matches?}
    H -- No --> I[Reject and log<br/>flag for manual review]
    H -- Yes --> J{Already processed?}
    J -- Yes --> K[Acknowledge, do nothing]
    J -- No --> L
    C --> L[Payment SUCCEEDED]
    D --> L
    L --> M{{One transaction: insert payment row,<br/>update order paid amount<br/>and payment status}}
    M --> N{Order fully paid?}
    N -- No --> O[PARTIALLY_PAID]
    N -- Yes --> P[PAID<br/>event: OrderPaid]
    P --> Q[Queue: notify admin by Zalo and email]
    B -- Credit --> R[No payment row.<br/>Debt is posted at hand-over<br/>see credit workflow]
```

### 4.2 Payment transaction states

```mermaid
stateDiagram-v2
    [*] --> PENDING: gateway request created
    [*] --> SUCCEEDED: cash or confirmed transfer
    PENDING --> SUCCEEDED: valid callback
    PENDING --> FAILED: gateway reports failure
    PENDING --> CANCELLED: customer cancels
    PENDING --> EXPIRED: timeout
    SUCCEEDED --> [*]
    FAILED --> [*]
    CANCELLED --> [*]
    EXPIRED --> [*]
    note right of SUCCEEDED
        Never edited or deleted.
        A refund is a new row
        linked to this one.
    end note
```

### 4.3 Order payment status

```mermaid
stateDiagram-v2
    [*] --> UNPAID
    UNPAID --> PARTIALLY_PAID: payment less than total
    UNPAID --> PAID: payment covers total
    PARTIALLY_PAID --> PAID: remaining amount received
    PAID --> PARTIALLY_REFUNDED: partial refund
    PARTIALLY_PAID --> PARTIALLY_REFUNDED: partial refund
    PARTIALLY_REFUNDED --> REFUNDED: everything refunded
    PAID --> REFUNDED: full refund
```

## 5. Inventory workflow

### 5.1 Stock in, stock out

```mermaid
flowchart TD
    subgraph IN[Stock in]
        A[Purchase order to supplier] --> B[Goods receipt: lines per unit received,<br/>whole quantity, cost per unit, expiry date]
        B --> C[Batch + one balance per unit<br/>movement RECEIPT per unit<br/>cost history row]
        R1[Customer return, sellable] --> R2[Movement RETURN_IN<br/>into original batch]
        J1[Positive adjustment] --> J2[Movement ADJUST_IN]
    end

    C --> S[(Batch balances per unit:<br/>on hand, reserved, total cost;<br/>batch expiry)]
    R2 --> S
    J2 --> S

    subgraph OUT[Stock out]
        S --> D{Sale}
        D -- Online order placed --> E[FEFO allocate<br/>movement RESERVE]
        E -- Shipped / picked up --> F[Movement SALE_ISSUE<br/>cost copied to order]
        E -- Order cancelled --> G[Movement RELEASE]
        D -- POS checkout --> F
        S --> H[Stock-take difference, damage]
        H --> I[Movement ADJUST_OUT]
        S --> K[Expired batch]
        K --> L[Movement WRITE_OFF<br/>loss at batch cost]
    end

    G --> S
    S --> CV[Explicit stock conversion:<br/>1 CARTON out, 24 CAN in,<br/>same batch, cost preserved]
    CV --> S
    S -. daily job .-> M[Alerts: low stock,<br/>near expiry, expired]
```

### 5.2 FEFO allocation of one order line (within its selling unit)

```mermaid
flowchart TD
    A[Need quantity Q of one selling unit<br/>e.g. 2 CARTON] --> B[Lock the stock row of that unit<br/>and its balances per batch]
    B --> C["Keep balances of that unit with available stock,<br/>in batches not blocked, not expired,<br/>meeting the minimum shelf life"]
    C --> D[Sort: earliest expiry first,<br/>no-expiry batches last,<br/>then earliest receipt]
    D --> E{"Total available covers Q?"}
    E -- No --> F[Fail, nothing allocated.<br/>Report stock held in other units:<br/>explicit conversion required first]
    E -- Yes --> G[Take from first batch<br/>min of available and remaining Q]
    G --> H[Write allocation row:<br/>order line, batch, unit, quantity, cost taken]
    H --> I{Remaining Q = 0?}
    I -- No --> J[Next batch] --> G
    I -- Yes --> K[Update balance reserved or on-hand and cost<br/>write movements in that unit]
    K --> L([Done])
```

### 5.3 Inventory status of an order

```mermaid
stateDiagram-v2
    [*] --> NOT_ALLOCATED: draft or parked bill
    NOT_ALLOCATED --> RESERVED: online order placed
    NOT_ALLOCATED --> ISSUED: POS checkout
    RESERVED --> ISSUED: shipped or picked up
    RESERVED --> RELEASED: order cancelled
    ISSUED --> PARTIALLY_RETURNED: partial return
    ISSUED --> RETURNED: full return or failed delivery
    PARTIALLY_RETURNED --> RETURNED: rest returned
```

## 6. Customer credit workflow

### 6.1 Debt creation and repayment

```mermaid
flowchart TD
    A[Admin enables credit for a customer] --> B[Customer buys:<br/>online order on credit, or<br/>POS sale with unpaid remainder]
    B --> C{Goods handed over?<br/>POS checkout or order COMPLETED}
    C -- Not yet --> D[Order is only UNPAID<br/>no debt recorded]
    D -- Cancelled before hand-over --> E([No ledger entry])
    D -- Handed over --> F
    C -- Yes --> F[Ledger: ORDER_CHARGE + unpaid amount<br/>customer balance increases<br/>order debt status OUTSTANDING]
    F --> G[Admin follows up:<br/>debt list, ageing, statement]
    G --> H[Customer pays some or all]
    H --> I[Staff records repayment:<br/>amount, method]
    I --> J{{One transaction:<br/>payment row,<br/>ledger PAYMENT - amount,<br/>allocate to open orders oldest first,<br/>update order paid amounts and balance}}
    J --> K{Order fully settled?}
    K -- No --> L[Order stays OUTSTANDING] --> G
    K -- Yes --> M[Order debt status SETTLED<br/>payment status PAID]
    F -. goods returned .-> N[Ledger: RETURN_CREDIT - amount]
    N --> G
    G -. uncollectable, with permission and reason .-> O[Ledger: WRITE_OFF<br/>order debt status WRITTEN_OFF]
    G -. correction, with permission and reason .-> P[Ledger: ADJUSTMENT]
```

### 6.2 Debt status of an order

```mermaid
stateDiagram-v2
    [*] --> NONE: nothing on credit
    NONE --> OUTSTANDING: unpaid amount posted to ledger at hand-over
    OUTSTANDING --> OUTSTANDING: partial repayment
    OUTSTANDING --> SETTLED: fully repaid or credited by return
    OUTSTANDING --> WRITTEN_OFF: admin write-off
    SETTLED --> [*]
    WRITTEN_OFF --> [*]
```

## 7. Supporting workflows

### 7.1 Customer group change

```mermaid
flowchart LR
    A[Customer registers<br/>group RETAIL] --> B[Submits wholesale request<br/>optional]
    B --> C[Request PENDING<br/>admin notified]
    C --> D{Admin decision}
    D -- Approve --> E[Group = WHOLESALE<br/>audit log written<br/>customer notified]
    D -- Reject --> F[Request REJECTED with reason<br/>customer notified]
    G[Admin edits customer directly] --> E
    E --> H[Next cart and orders use<br/>the wholesale price list]
```

### 7.2 Price resolution

```mermaid
flowchart TD
    A[Variant, quantity, buyer, time] --> B{Customer has own price list?}
    B -- Yes --> C[Use customer list]
    B -- No --> D[Use default list of customer group<br/>guest and walk-in = RETAIL]
    C --> E{Valid price row for the variant<br/>in this list?}
    D --> E
    E -- No --> F[Fall back to base list]
    E -- Yes --> G
    F --> G[Pick tier: highest min quantity<br/>not above the line quantity]
    G --> H[Unit price + explanation]
    H --> I[Promotion module applies<br/>eligible discounts]
    I --> J[Final line price,<br/>snapshot stored when order is placed]
```

### 7.3 Cancellation, return and refund

```mermaid
flowchart TD
    A[Cancel or return requested] --> B{Order state}
    B -- PENDING to READY, stock RESERVED --> C[Cancel order<br/>release reservation<br/>give back coupon usage]
    B -- SHIPPING, stock ISSUED --> D[Cancel order<br/>staff confirms goods are back]
    B -- COMPLETED --> E[Create return document<br/>lines, quantity, reason, condition]
    D --> F{Goods sellable?}
    E --> F
    F -- Yes --> G[RETURN_IN to original batch<br/>at original cost]
    F -- No --> H[No restock<br/>recorded as loss]
    C --> I{Money received<br/>or debt posted?}
    G --> I
    H --> I
    I -- Debt outstanding --> J[Reduce debt first:<br/>ledger RETURN_CREDIT]
    I -- Money received --> K[Record refund payment<br/>cash or transfer]
    I -- Neither --> L([Done])
    J --> K
    K --> L
    E -. reverses .-> M[Revenue and COGS reduced<br/>in the return period]
```
