# Inventory Management

Implemented in Phase 6 (`Inventory` module).

## 1. Single Warehouse Scope

- The store operates with **one active default warehouse** (`warehouses.code = MAIN`, `is_default = true`, `is_active = true`), resolved through `WarehouseDirectory::defaultWarehouseId()`.
- There is no multi-warehouse UI; all stock receipts, batch balances, allocations, and adjustments target the default warehouse.

## 2. Data Model

- `inventory_batches`: tracks `warehouse_id`, `product_variant_id`, optional `supplier_id`, `batch_code`, `manufactured_on`, `expires_on`, `received_at`, and `status` (`ACTIVE` | `BLOCKED`).
- `inventory_batch_balances`: holds `on_hand_quantity`, `reserved_quantity`, and `total_cost` per `(inventory_batch_id, product_variant_unit_id)`. Check constraints enforce `0 <= reserved_quantity <= on_hand_quantity`, `total_cost >= 0`, and `on_hand_quantity > 0 OR total_cost = 0`.
- `inventory_stocks`: cached totals per `(warehouse_id, product_variant_unit_id)` with generated `available_quantity`, `last_unit_cost`, and `average_unit_cost`. Acts as the lock anchor for concurrent operations.
- `inventory_transactions`: immutable append-only ledger recording every change (`RECEIPT` / `IN`, `SALE_ISSUE` / `OUT`, `RESERVE` / `RESERVATION`, `RELEASE`, `RETURN_IN` / `RETURN`, `ADJUST_IN` / `ADJUST_OUT` / `WRITE_OFF` / `ADJUSTMENT`) with `source_type`, `source_id`, `actor_type`, `actor_id`, `reason`, and resulting balances.

## 3. Invariants

- Stock is never updated silently; every quantity or cost change writes an `inventory_transactions` row inside the same transaction.
- `balance.on_hand_quantity = SUM(on_hand_change)`, `balance.reserved_quantity = SUM(reserved_change)`, and `balance.total_cost = SUM(cost_change)`.
