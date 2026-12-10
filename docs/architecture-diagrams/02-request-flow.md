# Request Flow Through the Layers

## A write request

Example: staff confirms an order (`POST /admin/orders/{order}/confirm`).

```mermaid
sequenceDiagram
    autonumber
    actor U as Staff browser
    participant MW as Middleware<br/>auth:admin, CSRF
    participant C as Controller
    participant FR as Form Request
    participant P as Policy / Gate
    participant S as Service<br/>use case
    participant A as Actions
    participant M as Models / Repositories
    participant DB as MySQL
    participant EV as Event dispatcher
    participant Q as Queue worker

    U->>MW: POST with CSRF token
    MW->>C: authenticated admin
    C->>FR: resolve request
    FR->>P: authorize - order.confirm
    P-->>FR: allowed
    FR-->>C: validated data
    C->>S: confirm(orderId, adminId)
    S->>DB: BEGIN
    S->>M: load order FOR UPDATE
    S->>S: check business rules
    S->>A: ChangeOrderStatus
    A->>M: update order, insert history
    M->>DB: write
    S->>EV: record OrderStatusChanged
    S->>DB: COMMIT
    EV-->>Q: dispatch after commit
    S-->>C: OrderData (DTO)
    C-->>U: redirect or JSON envelope
    Q->>Q: listeners - email, in-app notification
```

Points to notice:

- The controller makes exactly one service call and knows nothing about transactions.
- Authorisation happens before the service; sensitive services check again.
- The service owns `BEGIN … COMMIT`. Actions run inside it.
- Events leave only after commit; listeners run in the queue worker.
- The service returns a DTO, not an Eloquent model.

## A read request

```mermaid
flowchart LR
    R[Route] --> C[Controller]
    C --> Q[Query / view-model service<br/>composes contracts of several modules]
    Q --> P1[ProductCatalog]
    Q --> P2[PriceResolver]
    Q --> P3[StockQuery]
    P1 --> DB[(MySQL / cache)]
    P2 --> DB
    P3 --> DB
    Q --> V[Blade view or JSON resource]
```

Read paths skip Actions and transactions. A view model (for example the product listing) asks each owning module for its part and merges the result; Product itself never calls Pricing or Inventory.

## Decision guide

| Situation | Put the code in |
|---|---|
| Shape/format of input | Form Request |
| "May this user do this?" | Policy (and service for sensitive rules) |
| A use case from start to finish | Service method |
| A step reused by several use cases | Action |
| A complicated or reused query | Repository |
| Data passed to another module or a view | DTO |
| Something that may happen later and may be retried | Event + queued listener |
| Something that must be atomic with the use case | Direct call inside the service's transaction |
