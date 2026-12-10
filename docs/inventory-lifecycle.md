# Inventory Lifecycle

How stock enters, is held, is converted between units, leaves and is corrected — and what each operation writes.

**Revised in the Phase 2 correction:** stock is tracked per packaging unit. There is no base-unit stock; a carton stays a carton until someone explicitly converts it.

Business rules: [business-rules.md](business-rules.md) §4–6. Diagrams: [business-workflows.md](business-workflows.md) §5, [architecture-diagrams/08-stock-conversion-sequence.md](architecture-diagrams/08-stock-conversion-sequence.md).

## 1. Model

| Table | Role |
|---|---|
| `product_variant_units` | The units of a variant (can, carton…), each with a positive integer `conversion_factor` relative to the variant's reconciliation basis |
| `inventory_batches` | A lot of one variant: lot code, expiry date, status. Holds no quantity itself |
| `inventory_batch_balances` | **The stock.** One row per batch and unit: `on_hand_quantity`, `reserved_quantity`, `total_cost` |
| `inventory_stocks` | Totals per variant and unit; lock anchor; read by catalogue and POS |
| `inventory_transactions` | Immutable ledger: one row per change of a balance, in that balance's unit |
| `inventory_reservations` | Quantity held on a balance for a placed, not yet issued order line |
| `order_item_allocations` | Quantity issued from a balance for an order line, with the cost taken |
| `goods_receipts(+items)` | Inbound documents; each line is in the unit actually received |
| `stock_conversions(+items)` | Explicit conversion of stock from one unit to another |
| `stock_adjustments(+items)` | Corrections and write-offs, per unit |
| `product_cost_histories` | Purchase cost history per unit |

Quantities are **whole numbers** everywhere. Fractional quantities are not supported.

```
available (balance) = on_hand_quantity − reserved_quantity
unit cost (balance) = total_cost ÷ on_hand_quantity
```

### The running example

Tiger Beer 330 ml has two units:

| Unit | Factor | Basis? | Sold | Purchased |
|---|---:|---|---|---|
| CAN (lon) | 1 | Yes | Yes | Yes |
| CARTON (thùng 24 lon) | 24 | No | Yes | Yes |

## 2. Units and the reconciliation basis

- Every variant has one unit flagged `is_basis` with factor 1. Every other unit states how many basis units it contains. Factors are positive integers.
- Because every unit is defined against the same basis, definitions cannot contradict each other or form a cycle. Two units are convertible when `source quantity × source factor = target quantity × target factor` has a whole-number solution.
- The basis exists for **checking and reporting only**: it lets the system verify that a conversion neither created nor lost goods, compare an order in cartons with a delivery in cans, and add up sales of different units. Users never have to enter or read stock in the basis; stock is shown as "1 carton, 24 cans".
- The basis unit does not have to be sold or purchased (for cigarettes, the single stick can be the basis while only packs and cartons are traded).
- A simple product has a single unit, which is its own basis. Nothing else changes for it.
- A unit's factor cannot be changed once the unit has any stock transaction, because history and existing balances rely on it. A different pack size (a 20-can carton) is added as another unit.
- A unit with history cannot be deleted; it is deactivated (`is_active = 0`) and no longer offered for new purchases, sales or conversions into it. Remaining stock in a deactivated unit can still be sold out, converted out or adjusted.

## 3. Transaction types

Each ledger row is in the unit of the balance it changes and stores that unit's factor, the basis quantity change and the cost moved.

| Type | `on_hand_change` | `reserved_change` | `cost_change` | Source document |
|---|---|---|---|---|
| `RECEIPT` | + | 0 | + line total | Goods receipt |
| `RESERVE` | 0 | + | 0 | Order (placed online) |
| `RELEASE` | 0 | − | 0 | Order (cancelled) |
| `SALE_ISSUE` | − | − if it consumes a reservation, else 0 | − cost taken | Order (shipped / POS) |
| `RETURN_IN` | + | 0 | + cost put back | Order return, or cancelled shipped order |
| `CONVERT_OUT` | − | 0 | − cost moved | Stock conversion (source unit) |
| `CONVERT_IN` | + | 0 | + cost moved | Stock conversion (target unit) |
| `ADJUST_IN` | + | 0 | + | Stock adjustment |
| `ADJUST_OUT` | − | 0 | − | Stock adjustment |
| `WRITE_OFF` | − | 0 | − | Stock adjustment (expiry, damage) |

## 4. Cost rule

Cost lives on the balance as a total, not as a fixed unit price. One rule moves it, for every outgoing movement (sale, conversion out, negative adjustment, write-off):

```
cost taken = balance.total_cost                         when the quantity taken is all that is on hand
           = round(balance.total_cost × quantity ÷ on_hand_quantity)   otherwise
```

The balance's `total_cost` is reduced by exactly the cost taken. Consequences:

- Nothing is ever lost to rounding: when a balance reaches zero quantity its cost is exactly zero (a check constraint enforces it).
- Cost of goods sold is always the cost of the batch and unit actually issued.
- If the same batch receives the same unit at two different costs (bought loose cans, then broke a carton of that lot), that one balance holds their weighted average. It is an average **inside one batch and unit**, never across batches or products.

## 5. Stock in: goods receipt

1. Staff creates a `goods_receipts` draft, optionally from a purchase order. Each line states the **unit actually received**, a whole quantity, the cost per that unit, lot code, manufacture date and expiry date. The same delivery may have several lines of one product in different units.
2. Validation: unit active and purchasable; expiry mandatory when `products.track_expiry = 1`; expiry not in the past; warning when remaining shelf life is below `min_shelf_life_days`.
3. **Post** (`inventory.receipt.post`), one transaction:
   - lock the `inventory_stocks` rows of the units involved (create if missing), in id order;
   - find or create the batch by (variant, lot code). Lines of the same lot and expiry share one batch. A lot code that already exists with a *different* expiry date is rejected (the user must correct the code or date);
   - per line: find or create the batch's balance for that unit; `on_hand_quantity += quantity`, `total_cost += line_total`; insert a `RECEIPT` row;
   - update `inventory_stocks` of the unit (`last_unit_cost`, totals);
   - insert `product_cost_histories` when the unit's cost differs from its previous cost;
   - update `purchase_order_items.received_basis_quantity` and the purchase order status;
   - receipt → `POSTED`.
4. A posted receipt is immutable; errors are corrected by a stock adjustment.

### Example 1 — Receiving multiple units

Receipt GR-261128-0001, lot `L2611`, expiry 31/05/2027:

| Line | Unit | Quantity | Cost per unit | Line total |
|---|---|---:|---:|---:|
| 1 | CARTON | 1 | 480,000 | 480,000 |
| 2 | CAN | 24 | 21,000 | 504,000 |

After posting, batch `L2611` has two balances:

| Unit | On hand | Total cost | Unit cost |
|---|---:|---:|---:|
| CARTON | 1 | 480,000 | 480,000 |
| CAN | 24 | 504,000 | 21,000 |

The stock screen shows **1 carton and 24 cans** — not 48 cans. Two `RECEIPT` ledger rows are written, one per unit. For reconciliation only: basis quantity 1×24 + 24×1 = 48; batch cost 984,000.

## 6. Sellable test and FEFO order

A **batch** is sellable when `status = ACTIVE` and (`expires_on` is NULL or `expires_on − today ≥ products.min_shelf_life_days`). An expired batch is never sellable.

A **balance** is a candidate for a line when it is in the **requested unit**, its batch is sellable and `on_hand_quantity − reserved_quantity > 0`.

Order among candidates: batch `expires_on` ascending with NULL last, then `received_at`, then batch id.

## 7. Allocation algorithm

Input: order lines of (selling unit, whole quantity). Runs inside the caller's transaction.

1. Total the quantity needed per selling unit; sort units by id.
2. `SELECT … FOR UPDATE` the `inventory_stocks` rows of those units in that order.
3. For each unit, select its candidate balances in FEFO order `FOR UPDATE`.
4. If the candidates' available total is less than needed → fail with *insufficient stock in this unit*, reporting the quantity available in the requested unit **and** the stock the same variant holds in other units. Nothing is written.
5. Walk the balances, taking `min(available, remaining)` from each.
6. Write per piece:
   - **Reserve** (online placement): `inventory_reservations` row; balance `reserved_quantity += q`; `RESERVE` row.
   - **Issue** (POS checkout): cost taken by the rule in §4; `order_item_allocations` row; balance `on_hand_quantity −= q`, `total_cost −= cost`; `SALE_ISSUE` row.
7. Update `inventory_stocks` totals.

**The requested unit is never substituted.** A line for 1 carton is served only from carton balances. The system does not open a carton to sell cans and does not gather 24 cans to sell a carton.

### Example 2 — FEFO across batches, carton and cans in one order

Stock before:

| Batch | Expiry | Unit | Available | Total cost |
|---|---|---|---:|---:|
| B1 | 31/03/2027 | CARTON | 1 | 480,000 |
| B1 | 31/03/2027 | CAN | 5 | 105,000 |
| B2 | 30/06/2027 | CARTON | 3 | 1,410,000 |
| B2 | 30/06/2027 | CAN | 40 | 800,000 |

Order: **2 CARTON** (560,000 each) and **8 CAN** (25,000 each) — two separate order lines.

| Line | Taken from | Quantity | Cost taken |
|---|---|---:|---:|
| 1 CARTON | B1 carton balance (earliest expiry) | 1 | 480,000 (all of it) |
| 1 CARTON | B2 carton balance | 1 | round(1,410,000 × 1 ÷ 3) = 470,000 |
| 2 CAN | B1 can balance (earliest expiry) | 5 | 105,000 (all of it) |
| 2 CAN | B2 can balance | 3 | round(800,000 × 3 ÷ 40) = 60,000 |

Result: line 1 revenue 1,120,000, cost 950,000; line 2 revenue 200,000, cost 165,000. Order net revenue 1,320,000, COGS 1,115,000, gross profit 205,000.

Stock after: B1 empty in both units (cost 0); B2 CARTON 2 (940,000), CAN 37 (740,000).

### FEFO when the same product exists in several units

FEFO is applied **within the requested unit**. That is the only reading compatible with never converting silently, and it has one visible effect: the earliest-expiring goods may be sitting in a unit nobody is currently buying.

Example: B1 (expires 31/03) holds 2 cartons and no cans; B2 (expires 30/06) holds 40 cans. A customer buys 6 cans. They are taken from B2 — the only cans — although B1 expires first.

The system does not hide this. It raises a **FEFO advisory** wherever it matters:

- at POS and on the picking list: "An earlier-expiring batch (B1, 31/03) has stock only in CARTON. Convert to sell it first.";
- on the near-expiry report, which lists stock by batch **and unit**, so slow-moving units are obvious;
- on the conversion screen, which proposes the earliest-expiring batch that holds the source unit.

Acting on the advisory is a deliberate conversion by an authorised user (§9). After converting 1 carton of B1 into 24 cans, B1's cans become the first candidates and the same sale would take them.

## 8. Shortage in the requested unit

When allocation fails in step 4 the response names the alternatives, for example: "CARTON: 0 available. Same product in other units: 60 CAN."

- **Storefront:** availability is shown per unit. A unit with no sellable stock cannot be added to the cart, even when other units have stock.
- **POS:** the cashier sees the message and, with permission `inventory.convert`, a *Convert* shortcut that opens the conversion dialog pre-filled (source = a unit with stock, target = the requested unit, FEFO batch). After the conversion is posted the line is retried.
- **Online orders already placed** always hold a reservation in their own unit, so they cannot fall short later except through a batch block or expiry (§10).
- A daily list shows units that are out of stock while the same variant has convertible stock in another unit.

## 9. Stock conversion

An explicit, audited repacking of stock from one unit to another **unit of the same variant, inside one batch**.

### Rules

- Source and target units belong to the same variant (composite foreign keys enforce it) and are different.
- `source_quantity × source factor = target_quantity × target factor`, in whole numbers. The user enters the source quantity; the target quantity is computed. A quantity that does not divide evenly is rejected (23 cans cannot become a carton).
- Both directions are allowed: break (1 carton → 24 cans) and combine (24 cans → 1 carton). Combining needs all the cans in the same batch.
- Only **available** stock can be converted (on hand minus reserved). The batch must be `ACTIVE`.
- The target unit must be active. The source unit may be inactive (to empty it).
- A reason is mandatory. Permission `inventory.convert`.
- The request carries an idempotency key; a repeated submit returns the first document.

### Posting (one transaction)

1. Idempotency check (`stock_conversions.idempotency_key`).
2. Lock the `inventory_stocks` rows of both units (id order), then the source and target balances (create the target balance if missing).
3. Re-check available quantity and the divisibility rule under lock.
4. Cost moved = cost taken from the source balance by the rule in §4.
5. Source balance: `on_hand −= source_quantity`, `total_cost −= cost`; ledger row `CONVERT_OUT`.
6. Target balance: `on_hand += target_quantity`, `total_cost += cost`; ledger row `CONVERT_IN`.
7. Insert `stock_conversions` and `stock_conversion_items` with units, quantities, both factors as of now, `basis_quantity`, `cost_amount`, batch, warehouse, user, time, reason.
8. Update `inventory_stocks` of both units.

For each conversion line the two ledger rows sum to zero in `basis_quantity_change` and in `cost_change`. The batch's total quantity (in the basis) and total cost are therefore unchanged; check constraints on the line verify the quantity equation.

After commit: event `StockConverted`.

### Example 3 — Converting one unit into another

Batch B1 before:

| Unit | On hand | Total cost |
|---|---:|---:|
| CARTON | 2 | 960,000 |
| CAN | 10 | 210,000 |

Convert **1 CARTON → 24 CAN** (factor 24). Cost moved = round(960,000 × 1 ÷ 2) = 480,000.

| Ledger row | Unit | On-hand change | Basis change | Cost change |
|---|---|---:|---:|---:|
| `CONVERT_OUT` | CARTON | −1 | −24 | −480,000 |
| `CONVERT_IN` | CAN | +24 | +24 | +480,000 |
| **Sum** | | | **0** | **0** |

Batch B1 after:

| Unit | On hand | Total cost |
|---|---:|---:|
| CARTON | 1 | 480,000 |
| CAN | 34 | 690,000 |

Basis quantity 58 before and after. Batch cost 1,170,000 before and after.

### Example 4 — Cost preservation when the cost does not divide evenly

A carton bought for 500,000 is converted into 24 cans. The can balance receives 24 cans with a total cost of exactly 500,000 (20,833.33 per can on screen). As the cans are sold one by one, each sale takes 20,833 or 20,834 by the rule in §4, and the last can takes whatever remains. The 24 sales add up to exactly 500,000: the conversion and the later sales neither create nor lose a single đồng.

### Reversal

A wrong conversion is never edited or deleted. It is undone by a **reversing conversion** (`reverses_conversion_id`, unique — a conversion can be reversed once, and a reversal cannot itself be reversed). Permission `inventory.convert.reverse`; reason mandatory.

- A reversal restores the exact quantities **and the exact cost** of the original lines.
- It is allowed only while the target balance has had no other movement since the conversion (checked from the ledger under lock) and the converted quantity is still available. This guarantees the result is precisely the state before the mistake.
- If the target balance has moved on (some of the converted cans were sold), the reversal is refused and the user makes an ordinary conversion in the opposite direction for the quantity that is still there, costed by the normal rule.

### Example 5 — Reversing an incorrect conversion

The conversion of Example 3 (CV-261128-0001) was entered against the wrong product line and nothing has been sold since. Reversal CV-261128-0002:

| Ledger row | Unit | On-hand change | Cost change |
|---|---|---:|---:|
| `CONVERT_OUT` | CAN | −24 | −480,000 |
| `CONVERT_IN` | CARTON | +1 | +480,000 |

Batch B1 is back to CARTON 2 (960,000) and CAN 10 (210,000). Both documents and all four ledger rows remain in history.

## 10. Issue of a reserved order

At shipping (delivery) or completion (pick-up), per `ACTIVE` reservation, under the same locks:

- cost taken from the reserved balance by the rule in §4, as of the moment of issue;
- balance `on_hand −= q`, `reserved −= q`, `total_cost −= cost`; `SALE_ISSUE` row;
- reservation → `CONSUMED`; `order_item_allocations` row with `quantity`, `cost_amount`, `unit_cost`;
- `order_items.cost_total` and `orders.cost_total` set.

The unit and batches issued are exactly the ones reserved.

If a reserved batch was blocked, or expired or fell under the minimum shelf life before shipping, the issue stops with a clear message. Staff re-allocates the order (release + new allocation in the same unit, one transaction), converting stock first if the unit is short. A daily job lists reservations sitting on unsellable batches.

## 11. Release

On cancellation of a `RESERVED` order: per active reservation, balance `reserved −= q`, `RELEASE` row, reservation → `RELEASED`, totals updated.

## 12. Stock back in

Returned goods go back to the **same batch and the same unit** they were issued from.

| Case | Handling |
|---|---|
| Customer return, sellable | `RETURN_IN` on the original balance: quantity back, and the matching part of the allocation's `cost_amount` back (`cost_amount × returned ÷ quantity`, the last returned unit taking the remainder); `returned_quantity` and `returned_cost_amount` updated on the allocation |
| Customer return, not sellable | No stock movement; the cost is recorded as `order_returns.loss_amount` |
| Cancelled while shipping, goods back and sellable | `RETURN_IN` for the full allocation: exact quantity and exact cost |
| Cancelled while shipping, goods lost or spoiled | Not restocked; loss recorded through a stock adjustment referencing the order |

Return lines are always in the unit that was sold: a carton sold is returned as a carton. A customer bringing back only some cans of a carton they bought cannot be entered as a return line, because no whole unit of the order line came back. How the shop wants to treat that case (refuse, or refund by agreement and take the cans into stock) is an open business question listed in database-design.md §12.

## 13. Adjustments and write-offs

`stock_adjustments` types: STOCK_TAKE, DAMAGE, EXPIRY_WRITE_OFF, CORRECTION, OTHER. Each line targets one unit balance of one batch.

1. Draft lines: batch, unit, signed whole quantity; or a new batch (code, expiry, unit, cost) for found stock.
2. **Post** (`inventory.adjust.post`; large write-offs need `inventory.adjust.approve`), one transaction: lock; a decrease may not go below the balance's reserved quantity; cost out by the rule in §4, cost in at the balance's current unit cost (or the entered cost for a new balance); insert `ADJUST_IN` / `ADJUST_OUT` / `WRITE_OFF` rows; store before/after and `cost_impact`.
3. The document is then immutable.

Adjustments are for differences between the books and the shelf. **Repacking is not an adjustment**: taking 1 carton off and adding 24 cans with two adjustment lines would lose the link between them and the cost continuity, so the conversion document must be used.

## 14. Blocking a batch

`inventory.batch.block`: `status = BLOCKED` with a reason. A blocked batch is skipped by allocation and cannot be converted, in every unit. Existing reservations on it are listed for re-allocation. Both block and unblock are audited.

## 15. Expiry and stock alerts

Daily scheduled job:

| Check | Result |
|---|---|
| Balances with on-hand > 0 in batches with `expires_on < today` | "Expired stock" list by batch and unit; admin notification |
| Balances in batches expiring within the warning days | "Near expiry" list by batch and unit |
| Earlier-expiring batches holding stock only in units that are not selling | FEFO advisory list (convert suggestion) |
| Variants whose total stock in the basis (Σ sellable quantity × factor) ≤ `low_stock_threshold` | "Low stock" list |
| Units out of stock while other units of the variant have stock | "Convertible shortage" list |
| Reservations on unsellable batches | Action list |

Expired stock leaves the books only through an `EXPIRY_WRITE_OFF` adjustment.

## 16. Stock shown to customers and cashiers

Per unit, from `inventory_stocks`: in stock / low stock / out of stock on the storefront; exact per-unit quantities at POS and in admin ("Thùng: 3 · Lon: 37"). The authoritative check is always the allocation at order placement.

## 17. Purchase orders

`DRAFT → ORDERED → PARTIALLY_RECEIVED → RECEIVED`, or `CANCELLED` (only while nothing has been received). Each line records its purchasing unit, whole quantity and agreed cost per that unit. A purchase order moves no stock.

Receipts may arrive in other units than ordered (2 cartons ordered; 1 carton and 24 cans delivered). Progress is therefore tracked in the basis: `received_basis_quantity` against `basis_quantity`. The receipt, not the order, is what is booked, and it keeps the units actually delivered.

## 18. Invariants

Checked by constraints or by the nightly reconciliation:

```
balance.on_hand_quantity  = Σ inventory_transactions.on_hand_change    (per balance)
balance.reserved_quantity = Σ inventory_transactions.reserved_change   (per balance)
balance.total_cost        = Σ inventory_transactions.cost_change       (per balance)
balance.reserved_quantity = Σ ACTIVE inventory_reservations.quantity   (per balance)
0 ≤ reserved_quantity ≤ on_hand_quantity;  on_hand_quantity = 0 ⇒ total_cost = 0
inventory_stocks (per unit) = Σ of that unit's balances
per conversion line:  Σ basis_quantity_change = 0  and  Σ cost_change = 0
per batch:  Σ basis_on_hand_quantity changes only by receipts, issues, returns and adjustments — never by conversions
Σ order_item_allocations.quantity (per line) = order_items.quantity   once ISSUED
```

## 19. Events and permissions

Events (after commit): `GoodsReceived`, `StockConverted`, `StockAdjusted`, `StockLevelChanged` (unit ids; refreshes catalogue caches), `LowStockDetected`, `BatchNearExpiry`, `BatchExpired`.

Permissions: `inventory.view`, `inventory.receipt.create`, `inventory.receipt.post`, `inventory.convert`, `inventory.convert.reverse`, `inventory.adjust.create`, `inventory.adjust.post`, `inventory.adjust.approve`, `inventory.batch.block`, `inventory.reallocate`, `inventory.export`, `purchase.view`, `purchase.manage`, `product.unit.manage`.
