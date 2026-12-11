# Database Validation (Phase 12 §7 of the final report)

Schema reference: [database-design.md](database-design.md), [data-dictionary.md](data-dictionary.md), [database-erd.md](database-erd.md), [database-indexes.md](database-indexes.md).

## 1. Facts

| Item | Value |
|---|---|
| Migrations | 31 (30 up to Phase 11 + `2026_12_12_000900_add_performance_indexes`) |
| Target engine | MySQL 8.0, utf8mb4 / `utf8mb4_unicode_ci` |
| Engine actually used for every test and measurement | **MariaDB 10.4.32** (XAMPP) |
| Time storage | UTC, displayed in Asia/Ho_Chi_Minh |
| Money | integer VND (`BIGINT`), no floats |

**Limitation:** the migrations, CHECK constraints, locking/deadlock behaviour and query plans were validated on MariaDB 10.4 only. They have **not** been run on MySQL 8. MySQL 8 enforces CHECK constraints and handles gap locks differently; run the full suite and `database/perf/explain.php` on MySQL 8 staging before go-live.

## 2. Integrity rules validated by tests

Executed over the whole database after the financial and inventory scenarios (`tests/Feature/Qa/Support/Reconciler.php`, ~30 SQL checks; details in [qa-financial-inventory.md](qa-financial-inventory.md) §4):

- Stock balance per batch/unit = Σ inventory transactions; reserved quantity = Σ ACTIVE reservations; Σ allocations per order line = line quantity.
- `orders.cost_total` = Σ allocation cost snapshots (COGS is not recomputed from the current cost).
- `orders.paid_amount` = Σ succeeded payments; credit is a ledger, not a payment method.
- Customer credit balance = Σ credit ledger = Σ open debts; repayments applied oldest-first and never counted as revenue.
- Negative stock is rejected both by the service and by the database CHECK constraint.
- Same idempotency key twice creates nothing twice (checkout, payment, repayment).
- Seven real multi-process races (last units, double submit, parallel payments/repayments, cancel vs ship, cancel vs repay): no oversell, ledgers equal balances, no deadlock after fixes.

## 3. Defects found by validation and fixed

Seven (credit left after POS credit cancellation, double repayment on retry, sequence deadlock, 64-char idempotency keys, COGS on duplicate product lines, lock-order deadlocks, raw 1062 error on duplicate submit) — see [qa-financial-inventory.md](qa-financial-inventory.md) §7.

## 4. Known data-integrity gaps (not fixed)

| Gap | Effect |
|---|---|
| `StockQuery::availability` counts expired/blocked batches | Storefront may show "in stock" and then refuse at checkout |
| Reserved batch that expires before shipping | Order cannot be shipped; must be cancelled |
| No returns workflow for completed orders | Returns cannot be tested/recorded; revenue-period handling for returns is only specified (reduces revenue on the original sale date) |
| Failed (not expired) gateway payments keep the order unpaid holding stock | Needs manual cancel until a timeout job is added |
| Promotion usage reserved before a crash is not released by a job | Coupon usage can stick |
| Reversing a repayment does not amend its `payments` row | Report cross-checks should use the credit ledger |
| Idempotency keys, guest carts and old reservations are never purged | Slow growth; add purge commands |

## 5. Indexes

Performance work added one index, `idx_orders_ordered_at` (measured: order list 24 ms → 1 ms, orders-today 22.9 ms → 0.9 ms on 50,000 orders). Other hot paths (barcode, price resolution, FEFO candidates, order history, repayment allocation) were already index-served at ≤1 ms. Measured data and limits: [performance.md](performance.md).

## 6. Recommended pre-go-live database tasks

1. Build staging on MySQL 8; run `php artisan migrate --force`, the whole test suite and `database/perf/explain.php`.
2. Create a least-privilege application user; separate backup user ([backup-and-recovery.md](backup-and-recovery.md)).
3. Raise `innodb_buffer_pool_size` far above the XAMPP default (16 MB).
4. Enable the binary log for point-in-time recovery; schedule monthly restore drills.
