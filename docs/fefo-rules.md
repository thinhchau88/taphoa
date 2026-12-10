# FEFO Rules (First Expired, First Out)

Implemented in `App\Modules\Inventory\Services\StockAllocationService` (`StockAllocator`).

## 1. Candidate Selection

When allocating `quantity` of a `product_variant_unit_id`:

1. Lock `inventory_stocks` rows for all units in the request in ascending `product_variant_unit_id` order (`SELECT ... FOR UPDATE`).
2. Lock candidate `inventory_batch_balances` rows where:
   - `warehouse_id` = default warehouse
   - `product_variant_unit_id` = requested unit
   - `on_hand_quantity > reserved_quantity`
   - `inventory_batches.status = 'ACTIVE'`
   - `inventory_batches.expires_on IS NULL OR inventory_batches.expires_on >= today` (in shop timezone)
3. **Expired batches are never allocated.**

## 2. Allocation Ordering & No-Expiry Fallback

Candidates are sorted in strict FEFO order:

1. Dated batches before undated batches: `CASE WHEN expires_on IS NULL THEN 1 ELSE 0 END ASC`
2. Earliest valid expiration date first: `expires_on ASC`
3. Earliest receipt time: `received_at ASC`
4. Deterministic tie-breaker: `inventory_batches.id ASC`

If total available quantity across valid candidates is less than requested, allocation fails atomically (`BusinessException`, `inventory.insufficient_stock`) and negative stock is prevented.

## 3. Proportional Cost Consumption

When issuing stock from a balance (`issueReserved` or `allocateAndIssue`), cost is consumed proportionally using `Money::ratio($quantity, $onHandQuantity)`, with the last unit taking the exact remaining `total_cost`.
