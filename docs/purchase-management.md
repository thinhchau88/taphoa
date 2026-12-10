# Purchase Management

Implemented in Phase 6 (`Supplier` and `Inventory` modules).

## 1. Supplier Management

- `suppliers` (`SupplierService` / `SupplierDirectory`): CRUD with auto-generated `NCC-...` code, `name`, `search_name`, `contact_name`, `phone`, `email`, `tax_code`, `address`, `note`, `is_active`, and soft-delete protection once purchase orders exist.
- Admin routes: `/admin/suppliers` (`purchase.view`, `purchase.manage`).

## 2. Purchase Orders

- `purchase_orders` & `purchase_order_items` (`PurchaseOrderService` / `PurchaseOrderPort`):
  - Statuses: `DRAFT → ORDERED → PARTIALLY_RECEIVED → RECEIVED`, or `CANCELLED` (before receiving).
  - Each line records `product_variant_id`, `product_variant_unit_id`, `unit_name`, `conversion_factor`, `quantity`, `basis_quantity`, `unit_cost`, and `line_total`.
  - Admin routes: `/admin/purchase-orders`.

## 3. Receiving & Cost History

- `GoodsReceiptService::createAndPostReceipt()` (`GoodsReceiptPort`) receives goods (either directly or linked to a Purchase Order):
  - Creates or reuses `inventory_batches` (rejecting duplicate lot codes with mismatched `expires_on`).
  - Updates `inventory_batch_balances` and `inventory_stocks` (`last_unit_cost`, `average_unit_cost`, `total_cost`).
  - Writes `RECEIPT` rows in `inventory_transactions` and appends `product_cost_histories` whenever the unit purchase cost changes.
  - Updates `purchase_order_items.received_basis_quantity` and advances the PO status (`PARTIALLY_RECEIVED` / `RECEIVED`).
- Admin routes: `/admin/goods-receipts`.
