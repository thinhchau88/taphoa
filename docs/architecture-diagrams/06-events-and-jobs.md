# Events, Listeners and Jobs

Events are raised after the database transaction commits. Listeners are queued unless noted. No listener changes stock, money or debt.

## Event flow

```mermaid
flowchart LR
    subgraph Producers
        OR[Order]
        PY[Payment]
        CR[Credit]
        IN[Inventory]
        PRI[Pricing]
        CU[Customer]
        CAT[Catalogue modules]
    end

    subgraph Events
        E1([OrderPlaced])
        E2([OrderStatusChanged])
        E3([OrderCompleted])
        E4([OrderCancelled])
        E5([OrderPaid])
        E6([OrderReturnCompleted])
        E7([PaymentFailed])
        E8([RefundRequired])
        E9([DebtPosted / DebtRepaymentRecorded])
        E10([StockLevelChanged / StockConverted])
        E11([LowStockDetected / BatchNearExpiry / BatchExpired])
        E12([PriceChanged])
        E13([CustomerGroupRequested / CustomerGroupChanged])
        E14([ProductChanged / CategoryChanged / SliderChanged])
    end

    subgraph Consumers
        NO[Notification<br/>email, Zalo, in-app]
        RE[Report<br/>mark day for rebuild]
        CA[Cache invalidation]
        AU[Audit log]
    end

    OR --> E1 & E2 & E3 & E4 & E5 & E6
    PY --> E7 & E8
    CR --> E9
    IN --> E10 & E11
    PRI --> E12
    CU --> E13
    CAT --> E14

    E1 --> NO
    E2 --> NO
    E4 --> NO
    E5 --> NO
    E7 --> NO
    E8 --> NO
    E11 --> NO
    E13 --> NO
    E3 --> RE
    E6 --> RE
    E9 --> RE
    E5 --> RE
    E10 --> CA
    E12 --> CA
    E14 --> CA
    E12 --> AU
    E13 --> AU
```

## Notification matrix

| Event | Admin | Customer |
|---|---|---|
| `OrderPlaced` (online) | In-app, email | Email |
| `OrderPaid` | **Zalo + email**, in-app | Email (online) |
| `OrderStatusChanged` | — | Email |
| `OrderCancelled` | In-app | Email |
| `PaymentFailed` | — | Email with retry link |
| `RefundRequired` | In-app | — |
| `CustomerGroupRequested` | In-app | — |
| `CustomerGroupChanged` | — | Email |
| `LowStockDetected`, `BatchNearExpiry`, `BatchExpired` | In-app, daily email digest | — |
| `DebtRepaymentRecorded` | — | Email receipt (if email exists) |

Channels and recipients are configurable in settings; Zalo is used only when its channel is configured.

## Scheduled jobs

| Job | Frequency | Module |
|---|---|---|
| Expire unpaid gateway orders | every minute | Sales |
| Query pending gateway transactions | every 5 minutes | Payment |
| Stock scan: low stock, near expiry and expired by batch and unit, FEFO advisories, convertible shortages, reservations on unsellable batches | daily 06:00 | Inventory |
| Purge guest carts | daily | Cart |
| Purge expired idempotency keys and old login logs | daily | Shared, Auth |
| Rebuild marked daily summaries | every 10 minutes | Report |
| Rebuild yesterday's summaries in full | nightly | Report |
| Reconciliation: stock, payments, credit, order totals | nightly | Report |
| Retry failed notifications | every 15 minutes | Notification |

## Queue characteristics

- Driver: database (`jobs`), dispatch after commit, 3 tries with back-off, failures kept in `failed_jobs` and shown on the admin health page.
- Listeners are idempotent; notifications additionally use a de-duplication key.
- A stopped worker delays emails and summaries but never affects orders, stock, payments or debt.
