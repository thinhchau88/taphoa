# Stock Conversion Between Units

An explicit, audited repacking of stock from one unit to another unit of the same variant, inside one batch. Rules and worked examples: [../inventory-lifecycle.md](../inventory-lifecycle.md) §9.

## Posting a conversion

Example: convert 1 CARTON into 24 CAN of Tiger Beer, batch B1.

```mermaid
sequenceDiagram
    autonumber
    actor U as Authorised user<br/>admin or POS
    participant C as Conversion controller
    participant P as Policy
    participant In as Inventory - StockConverter
    participant Pd as Product
    participant DB as MySQL
    participant Q as Queue

    U->>C: Convert 1 CARTON to CAN, batch B1, reason, idempotency key
    C->>P: inventory.convert
    P-->>C: allowed
    C->>In: convert(request)
    In->>Pd: unitsOfVariant(variant)
    Pd-->>In: CARTON factor 24, CAN factor 1, both of this variant
    In->>In: target quantity = 1 x 24 / 1 = 24, whole number
    In->>DB: BEGIN
    In->>DB: idempotency key - insert or return existing document
    In->>DB: lock stock rows of CARTON and CAN, by id
    In->>DB: lock source balance B1-CARTON and target balance B1-CAN
    alt batch not ACTIVE or source available less than 1
        In->>DB: ROLLBACK
        In-->>C: error - cannot convert
    else allowed
        In->>In: cost moved = share of source balance cost
        In->>DB: source balance - on hand -1, cost -480,000
        In->>DB: ledger CONVERT_OUT, CARTON, basis -24, cost -480,000
        In->>DB: target balance - on hand +24, cost +480,000
        In->>DB: ledger CONVERT_IN, CAN, basis +24, cost +480,000
        In->>DB: conversion document and line with units, quantities, factors, cost, user, reason
        In->>DB: update unit stock totals
        In->>DB: COMMIT
        In-->>C: conversion CV-261128-0001
        C-->>U: New stock - CARTON 1, CAN 34
        In--)Q: StockConverted (after commit)
    end
```

## What is preserved

```mermaid
flowchart LR
    subgraph Before[Batch B1 before]
        A1[CARTON<br/>2 units<br/>960,000]
        A2[CAN<br/>10 units<br/>210,000]
    end
    subgraph After[Batch B1 after]
        B1[CARTON<br/>1 unit<br/>480,000]
        B2[CAN<br/>34 units<br/>690,000]
    end
    A1 -->|"CONVERT_OUT<br/>1 carton, 480,000"| X((Conversion<br/>factor 24))
    X -->|"CONVERT_IN<br/>24 cans, 480,000"| B2
    A1 -.->|"remaining 1"| B1
    A2 -.->|"existing 10"| B2
```

| Check | Before | After |
|---|---:|---:|
| Quantity in the reconciliation basis (cartons × 24 + cans) | 58 | 58 |
| Batch total cost | 1,170,000 | 1,170,000 |
| Batch and expiry date of the goods | B1 | B1 |

## Reversing a conversion

```mermaid
flowchart TD
    A["User asks to reverse CV-0001<br/>permission inventory.convert.reverse, reason"] --> B{Already reversed?}
    B -- Yes --> Z1[Refuse]
    B -- No --> C[Lock both unit stock rows and both balances]
    C --> D{"Target balance untouched since the conversion<br/>and converted quantity still available?"}
    D -- No --> Z2[Refuse reversal.<br/>User makes a normal conversion in the<br/>opposite direction for what is left]
    D -- Yes --> E["New document CV-0002<br/>marked as reversing CV-0001"]
    E --> F["CONVERT_OUT on CAN, 24 units, 480,000<br/>CONVERT_IN on CARTON, 1 unit, 480,000"]
    F --> G[Balances are exactly as before CV-0001.<br/>Both documents and all four ledger rows remain]
```

## Notes

- A sale never triggers a conversion. When a unit is short, checkout fails with the stock available in other units; the conversion is a separate decision, transaction and document, after which the sale is retried.
- Conversions and sales of the same unit queue on the same stock-row locks, so a sale cannot take stock that a conversion is moving, and stock cannot go negative.
- Combining (24 CAN → 1 CARTON) is the same operation with the roles swapped; it requires all 24 cans in one batch, so a carton always has a single expiry date.
