# Stock Workflows

Implemented in Phase 6 (`Inventory` module).

## 1. Reservation & Release

- **Reserve (`StockAllocator::reserve`):**
  - Idempotent via `idempotency_key` and guarded against duplicate `ACTIVE` reservations for the same `(reference_type, reference_id)`.
  - Allocates FEFO, increments `reserved_quantity` (leaving `on_hand_quantity` unchanged), creates `inventory_reservations` (`ACTIVE`), and writes `RESERVE` ledger rows.
- **Release (`StockAllocator::release`):**
  - Idempotent: if no `ACTIVE` reservations exist for `(reference_type, reference_id)`, returns cleanly.
  - Decrements `reserved_quantity`, marks reservations `RELEASED`, and writes `RELEASE` ledger rows.
- **Issue Reserved (`StockAllocator::issueReserved`):**
  - Re-verifies batch status and expiration, deducts `on_hand_quantity`, `reserved_quantity`, and proportional `total_cost`, marks reservations `CONSUMED`, and writes `SALE_ISSUE` ledger rows.

## 2. Stock Adjustments

- Two-step workflow (`StockAdjustmentService` / `StockAdjustmentPort`):
  1. **Create Draft (`inventory.adjust.create`):** specifies type (`STOCK_TAKE`, `DAMAGE`, `EXPIRY_WRITE_OFF`, `CORRECTION`, `OTHER`), mandatory `reason`, unit, batch (required for decreases), and signed `quantity_change`.
  2. **Confirm / Post (`inventory.adjust.post`):** locks stocks and balances, blocks reducing `on_hand_quantity` below `reserved_quantity`, computes cost impact, updates balances/stocks, writes `ADJUST_IN` / `ADJUST_OUT` / `WRITE_OFF` ledger rows, and records `audit_logs`.
- Admin routes: `/admin/stock-adjustments`.

## 3. Admin Visibility & Alerts

- `/admin/inventory`: Stock overview (`on_hand`, `reserved`, `available`, `total_cost`, `average_unit_cost`).
- `/admin/inventory/batches`: Batch list with expiry dates and remaining quantities.
- `/admin/inventory/transactions`: Traceable stock ledger history.
- `/admin/inventory/alerts`: Low-stock alerts and expired / near-expiry batch alerts.
