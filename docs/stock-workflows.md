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

## 3. Stock Unit Conversion (Split / Merge & Reversal)

- Explicit, audited unit repacking within the same `product_variant_id` and same `ACTIVE` non-expired `inventory_batch_id` (`StockConversionService` / `StockConversionPort`, guarded by `inventory.convert`):
  1. **Zero Silent Conversion:** Normal Online and POS sales never automatically convert stock from another unit.
  2. **Convert (`StockConversionPort::convert`):**
     - Supports both **splitting** (e.g., `1 Thùng 24 → 24 Chai`, `1 Thùng 24 → 4 Lốc 6`) and **merging** (e.g., `24 Chai → 1 Thùng 24` in the same batch).
     - Enforces exact whole-number basis conservation (`source_quantity × source_factor = target_quantity × target_factor`) and DB composite FKs + 5 `CHECK` constraints on `stock_conversion_items`.
     - Moves exact proportional cost (`Money::ratio`, sweeping remaining `total_cost` when `source_quantity == on_hand_quantity` — zero rounding drift).
     - Protects `reserved_quantity`, blocks `BLOCKED`/expired batches and inactive target units, allows draining inactive source units, and deduplicates via `idempotency_key`.
     - Writes immutable `stock_conversions` (`CV-...`), `stock_conversion_items`, paired `CONVERT_OUT` / `CONVERT_IN` ledger rows (net `basis_quantity_change = 0`, net `cost_change = 0`), and `audit_logs`.
  3. **Reversal (`StockConversionPort::reverse`):**
     - Conversion documents are append-only (never edited or deleted).
     - Undoes a conversion at most once (`reverses_conversion_id` unique) only if `target_balance_id` has had **no subsequent inventory transaction** after the original `CONVERT_IN` and still holds sufficient available quantity, restoring the exact original quantities and `cost_amount`.
  4. **Shortage Alerts & POS Quick Conversion:**
     - Insufficient-stock errors (`inventory.insufficient_stock`, `sales.insufficient_stock`) report sellable stock held in alternative units of the same variant (`StockQuery::alternativeUnitsAvailability`).
     - Admin routes: `/admin/stock-conversions` (`index`, `create`, `options`, `store`, `show`, `reverse`).
     - POS quick-convert modal & routes: `/pos/stock-conversions/options` and `/pos/stock-conversions` (`permission:inventory.convert`).

## 4. Admin Visibility & Alerts

- `/admin/inventory`: Stock overview (`on_hand`, `reserved`, `available`, `total_cost`, `average_unit_cost`).
- `/admin/inventory/batches`: Batch list with expiry dates and remaining quantities.
- `/admin/inventory/transactions`: Traceable stock ledger history (including `CONVERT_OUT` and `CONVERT_IN`).
- `/admin/inventory/alerts`: Low-stock alerts and expired / near-expiry batch alerts.
- `/admin/stock-conversions`: Explicit unit conversion history, FEFO-assisted creation, and reversal.
