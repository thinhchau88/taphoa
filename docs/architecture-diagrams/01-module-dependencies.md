# Module Dependencies

Arrows mean "may call the public contracts of". Solid arrows are synchronous calls; dashed arrows are ports (an interface declared in the shared kernel and implemented by the upper module) or events.

```mermaid
flowchart TD
    subgraph UI[Interfaces - controllers, views, assets]
        SF[Storefront]
        AD[Admin]
        PS[POS screen]
    end

    subgraph CH[Channel modules]
        CART[Cart]
        POS[POS]
    end

    SALES[Sales engine<br/>quote, placeSale, fulfilment]

    subgraph CORE[Commercial core]
        ORDER[Order]
        PAY[Payment]
        CREDIT[Credit]
        INV[Inventory]
        PROMO[Promotion]
        PRICE[Pricing]
    end

    subgraph CAT[Catalogue and parties]
        PROD[Product]
        CATG[Category]
        BRAND[Brand]
        CUST[Customer]
        SUP[Supplier]
        SLIDER[Slider]
    end

    subgraph FND[Foundation]
        AUTH[Auth]
        ADMIN[Admin]
        ROLE[Role]
        SET[Setting]
        SHARED[Shared kernel]
    end

    NOTI[Notification]
    REP[Report]

    SF --> CART
    SF --> SALES
    PS --> POS
    AD --> SALES
    CART --> SALES
    POS --> SALES
    CART --> PROD
    POS --> PROD
    POS --> CREDIT
    POS --> INV

    SALES --> PRICE
    SALES --> PROMO
    SALES --> INV
    SALES --> ORDER
    SALES --> PAY
    SALES --> CREDIT
    SALES --> CUST
    SALES --> PROD

    PROMO --> PRICE
    PRICE --> PROD
    INV --> PROD
    INV --> SUP
    CREDIT --> PAY
    CREDIT --> CUST
    SUP --> PROD
    PROD --> CATG
    PROD --> BRAND

    PAY -. OrderPaymentPort .-> ORDER
    CREDIT -. OrderDebtPort .-> ORDER

    AUTH --> CUST
    AUTH --> ADMIN
    ADMIN --> ROLE

    CORE --> SHARED
    CAT --> SHARED
    CORE --> SET

    CORE -. events .-> NOTI
    CAT -. events .-> NOTI
    REP -. read only .-> CORE
    REP -. read only .-> CAT
```

## Rules the diagram encodes

1. Nothing below Sales calls Sales, Cart or POS.
2. Order has no outgoing calls to Inventory, Payment or Credit. They reach Order only through the two ports.
3. Pricing does not know Promotion; Product does not know Pricing or Inventory.
4. Notification and Report are leaves: nothing depends on them.
5. Every module may use Shared and Setting.

## Cycles that were removed

| Would-be cycle | Resolution |
|---|---|
| Order ↔ Payment | Payment → `OrderPaymentPort`; refunds on cancel are requested by Sales |
| Order ↔ Credit | Credit → `OrderDebtPort`; debt posting is requested by Sales |
| Order ↔ Inventory | Inventory receives an opaque order reference; Sales passes results to Order |
| Payment ↔ Credit | Credit calls Payment to create the money row of a repayment; Payment never calls Credit |
| Pricing ↔ Promotion | Promotion consumes priced lines; Sales fixes the calculation order |
| Product ↔ Pricing/Inventory | Composition for display happens in interface-level view models |
