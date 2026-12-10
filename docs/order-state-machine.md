# Order State Machine (Phase 7)

Implemented in `App\Modules\Order\Services\OrderStateMachine` and `OrderService`.

## 1. Allowed Order Status Transitions
- `PENDING` -> `CONFIRMED`, `PROCESSING`, `SHIPPING`, `DELIVERED`, `COMPLETED`, `CANCELLED`
- `CONFIRMED` -> `PROCESSING`, `SHIPPING`, `DELIVERED`, `COMPLETED`, `CANCELLED`
- `PROCESSING` -> `SHIPPING`, `DELIVERED`, `COMPLETED`, `CANCELLED`
- `SHIPPING` -> `DELIVERED`, `COMPLETED`, `CANCELLED`
- `DELIVERED` -> `COMPLETED`, `CANCELLED`
- `COMPLETED` -> *(terminal — no further transitions)*
- `CANCELLED` -> *(terminal — no further transitions)*

Backward transitions are always rejected (`order.invalid_transition`).

## 2. Preconditions & Inventory Integration
- **Gateway precondition:** Orders using `MOMO` or `ZALOPAY` cannot move past `PENDING` (except to `CANCELLED`) until `payment_status === PAID`.
- **Fulfilment rule:** Only `DELIVERY` orders may transition to `SHIPPING`.
- **ONLINE (`DELIVERY` / `PICKUP`):** Stock is **reserved** (`RESERVED`) at placement. Stock is **physically issued** (`ISSUED` via `StockAllocator::issueReserved`) when entering `SHIPPING`, `DELIVERED`, or `COMPLETED`, recording `order_item_allocations` and batch costs.
- **POS (`COUNTER`):** Stock is **allocated & issued** immediately (`COMPLETED`, `ISSUED`) at placement.
- **Cancellation:**
  - If `inventory_status === RESERVED`: releases reservations (`StockAllocator::release` -> `RELEASED`).
  - If `inventory_status === ISSUED`: returns allocated quantities to batch balances (`StockAllocator::returnToStock` -> `RETURNED`).
  - If `netPaid > 0`: creates a `PENDING` `Refund` obligation (`CANCELLATION`).
