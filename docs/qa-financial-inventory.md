# QA — Financial and Inventory Validation (Phase 12 §2 and §3)

What was checked, with which numbers, what reconciles, which bugs were found and fixed, and what this QA does **not** prove.

All tests live in `tests/Feature/Qa/` and run through the real module contracts (`SaleCheckout`, `GoodsReceiptPort`, `StockAllocator`, `StockAdjustmentPort`, `PaymentProcessor`, `CreditLedger`, `DashboardMetrics`, `ReportCatalog`). No row is inserted by hand except where a test deliberately attacks the database (§6).

## 1. Environment and limitations (read first)

| | |
|---|---|
| Server used | **MariaDB 10.4.32 (XAMPP), not MySQL 8.** The project targets MySQL 8. |
| PHP / Laravel | 8.2.12 / 12 |
| Test databases | `taphoa_test_qa` (feature tests, `RefreshDatabase`) and `taphoa_test_qa_conc` (multi-process test); both `utf8mb4_unicode_ci`. The development database `taphoa` was never touched. |

What that means:

- Lock behaviour (row locks, gap locks, `INSERT … ON DUPLICATE KEY UPDATE`, deadlock detection) is the same InnoDB design in both servers, and the deadlock fixed in §7 (bug 3) is a documented InnoDB behaviour that MySQL 8 shares. But **every concurrency and constraint result below was observed on MariaDB 10.4 only**. Re-run `tests/Feature/Qa` on a MySQL 8 server before quoting it as a MySQL 8 result.
- `CHECK` constraints are enforced by MariaDB ≥ 10.2.1 and MySQL ≥ 8.0.16; §6 proves they are enforced on the server used here.
- The concurrency test runs real OS processes, so it needs `proc_open` and a MySQL-family server and creates the extra database `<DB_DATABASE>_conc` (needs `CREATE DATABASE`). It skips itself, with the reason, if any of that is missing. `QA_SKIP_CONCURRENCY=1` skips it on purpose. It adds one more `migrate:fresh --seed` (about 2–3 minutes on this machine) to a run.
- Timings in this document are from a busy developer PC; they are not benchmarks.

## 2. How to run

```bash
# own database, never the shared test database while other work is running
DB_DATABASE=taphoa_test_qa php artisan test tests/Feature/Qa
# only the fast, transaction-wrapped tests
DB_DATABASE=taphoa_test_qa php artisan test tests/Feature/Qa/FinancialReconciliationTest.php tests/Feature/Qa/InventoryIntegrityTest.php
# skip the multi-process test
QA_SKIP_CONCURRENCY=1 php artisan test tests/Feature/Qa
```

| File | Purpose |
|---|---|
| `QaFixtures.php`, `QaTestCase.php` | Builders: multi-unit product, prices, receipts, customers, POS/online requests |
| `Support/Reconciler.php` | The whole-database reconciliation (§4): 30 SQL checks, each must return zero rows |
| `FinancialReconciliationTest.php` | §3 scenario, reports and dashboard comparison, credit cancellation, rounding, guards |
| `InventoryIntegrityTest.php` | §5 inventory scenarios |
| `ConcurrencyTest.php`, `Support/concurrency_worker.php` | §6 multi-process races |

## 3. Financial scenario (hand-computed)

One shop day. Product "Bia Tiger" sold as **can** (basis) and **carton of 24**, prices can 25,000 and carton 560,000. Stock is the example of `docs/financial-calculations.md` §12:

| Batch | Expiry | Cartons | Cans |
|---|---|---|---|
| B1 | +2 months | 1, cost 480,000 | 5, cost 105,000 (21,000 each) |
| B2 | +4 months | 3, cost 1,410,000 (470,000 each) | 40, cost 800,000 (20,000 each) |

| # | Order | Hand calculation |
|---|---|---|
| O1 | POS, credit customer. 2 cartons (5 % = 56,000 off) + 8 cans (10,000 off), order discount 100,001, 500,000 cash (600,000 tendered) + 300,000 transfer, remainder on credit | Gross 1,120,000 + 200,000 = 1,320,000; item discounts 66,000; order discount 100,001 → **grand total 1,153,999**. Lines after discount 1,064,000 / 190,000 → order discount shares by largest remainder 84,849 + **15,152** = 100,001 (15,151.67 rounds up; 84,849.33 down) → net 979,151 / 174,848. Paid 800,000, **credit 353,999**. FEFO within each unit: cartons 1 from B1 (480,000) + 1 from B2 (470,000) = 950,000; cans 5 from B1 (105,000) + 3 from B2 (60,000) = 165,000 → **COGS 1,115,000** |
| O2 | ONLINE COD, 5 cans + 30,000 shipping; confirmed → shipping → completed; cash 155,000 on delivery | Grand total 155,000, COGS 5 × 20,000 = 100,000, shipping income 30,000 |
| O3 | ONLINE, 1 carton, 200,000 cash deposit, cancelled while reserved | Stock released; refund obligation 200,000; 120,000 paid out → `PARTIALLY_REFUNDED`, obligation still PENDING for 80,000 |
| O4 | POS walk-in, 1 carton, 560,000 cash (600,000 tendered), cancelled | Carton returns to B2 at 470,000; refund of the **applied** 560,000 (not the tendered 600,000), paid in full → `REFUNDED` |
| O5 | POS credit customer, 3 cans entirely on credit (75,000) | COGS 3 × 20,000 = 60,000 |
| O6 | ONLINE COD, 4 cans, shipped (stock issued, cost 80,000) then cancelled (failed delivery) | Cans return to B2 at 80,000; no revenue |
| R1 | Credit customer repays 400,000 by transfer | Oldest debt first: O1 353,999 (settled → O1 `PAID`), O5 46,001; **balance 28,999** |

Expected figures (all asserted):

| Figure | Value | How |
|---|---:|---|
| Net revenue | 1,353,999 | 1,153,999 (O1) + 125,000 (O2) + 75,000 (O5); cancelled O3/O4/O6 and shipping excluded |
| – POS / online | 1,228,999 / 125,000 | |
| Shipping income | 30,000 | O2 |
| COGS | 1,275,000 | 1,115,000 + 100,000 + 60,000 |
| Gross profit | 78,999 | 1,353,999 − 1,275,000 |
| Gross sales / discounts (revenue report) | 1,520,000 / 166,001 | 66,000 + 100,001 |
| Collected from sales | 1,715,000 | 800,000 + 155,000 + 200,000 + 560,000 |
| Collected from debt | 400,000 | R1, never revenue |
| Refunds paid | 680,000 | 120,000 + 560,000 |
| Net cash collected | 1,435,000 | 1,715,000 + 400,000 − 680,000 |
| Receivables | 28,999 (1 debtor) | |
| Stock | cartons 2 on hand = 940,000; cans 29 on hand = 580,000; reserved 0; valuation 1,520,000 | |
| Orders counted (placed / cancelled) | 3 / 3 | |

The same numbers are read back from **three** independent places and must agree: the order rows, `DashboardMetrics::snapshot()` and the `ReportCatalog` definitions (`revenue`, `gross-profit`, `cogs`, `payments`, `debt`, `stock-valuation`) through `ReportRunner::totals()` — the SQL behind the CSV exports.

COGS is also proven to come from snapshots: after the scenario a 100-can batch at 90,000 each is received and every price is changed; dashboard figures before and after are identical, and only stock valuation moves (+9,000,000).

Other financial checks:

- **Rounding**: 7.5 % of 99,999 = 7,499.925 → **7,500** (half-up); 100 over lines 92,499 / 33,333 → 73.51 / 26.49 → **74 / 26**; 10 over three equal lines → 4 / 3 / 3; unit cost 100,000.67 consumed as 100,001 + 100,001 + 100,000 = 300,002 exactly.
- **Guards** (all rejected with no row created): payment above total, order discount above subtotal, line discount above line, zero quantity, quantity above stock, walk-in on credit, payment above the amount still due.
- **Cancelling a credit order**: see §7 bug 1.

## 4. What reconciles

`Support/Reconciler.php` runs after every scenario over the **whole** test database (not only the rows the scenario created). Each check is a query that must return no rows.

| Area | Check |
|---|---|
| Inventory | Each batch balance (on hand, reserved, cost) = Σ of its ledger rows; the last ledger row's "after" values = the balance; balance reserved = Σ ACTIVE reservations; never negative, never reserved > on hand, empty balance has zero cost; unit stock = Σ of its balances (on hand, reserved, cost); every balance has a stock row; basis change = unit change × factor |
| Orders | Σ allocations = line quantity for issued/returned orders; reserved/released orders have no allocations and no cost; line cost = Σ its allocations; `orders.cost_total` = Σ allocations = Σ `SALE_ISSUE` ledger cost of the order; grand total formula; Σ allocated order discount = order discount; line and order amounts add up; revenue date only on completed orders |
| Payments | `paid_amount` = succeeded IN order payments + repayment allocations (including reversals); `refunded_amount` = succeeded OUT payments; refund obligation paid = Σ its payouts and ≤ amount; payment status follows `docs/financial-calculations.md` §8; never paid beyond what is due |
| Credit | Account balance = Σ ledger = Σ OPEN debt outstanding; ledger running balance chain; debt settled = Σ its allocations; order credit amount = its debt; a cancelled order has no open debt |

## 5. Inventory scenarios

| Scenario | Result |
|---|---|
| Multi-unit receiving | One batch per variant, one balance per unit, basis change 3 cartons = 72; same batch code with another expiry refused; zero quantity and negative cost refused |
| FEFO | Per unit: 5 cartons → 1 from the 10-day batch, 2 from the 30-day batch, 2 from the no-expiry batch (never converted from cans); the **expired** and the **blocked** batches (10 cartons) are never allocated, a request for 4 more fails, and a POS sale of 1 more fails with nothing created (no order, no ledger row, no payment) |
| Cost remainder | 300,002 over 3 units → 100,001 / 100,001 / 100,000 |
| Reservations | 5 reserved across two batches; a second order for 3 when 2 are free is refused; the last 2 reserved; a counter sale of 1 refused; cancelling releases exactly 5; shipping converts a reservation into an issue at the right batch and cost |
| Returns | An issued order (4 + 2 units over two batches) cancelled → each piece returns to **its own batch at its own cost**, balances equal the "before" state to the đồng; a cancelled order cannot be cancelled or shipped again |
| Adjustments | Below the reserved quantity refused (also below zero); exactly down to the reserved quantity allowed (−6 × 30,000 = −180,000); posting twice and posting a cancelled draft refused; a stock-take gain creates a new batch at its stated cost |
| Database constraints | The server refuses reserved > on hand, negative on hand, negative cost, empty balance with a value, unit stock reserved > on hand or negative, a zero-quantity reservation |
| Duplicate processing | The same checkout key twice (online and POS): one order, one reservation set, one payment, one debt; the same payment key twice: one payment; the same repayment key twice: debt reduced once (bug 2); 64-character keys work (bug 4) |
| Two lines of one product | Each line gets its own allocations and cost (bug 5); a piece spanning two lines is split to the đồng |

## 6. Real concurrency

`ConcurrencyTest` starts 4–12 PHP processes (`proc_open`), each boots the application, resolves its services and busy-waits for a shared start time, so the requests hit MySQL at the same instant (the test asserts the workers fired within 1.5 s of each other). It runs against `<DB_DATABASE>_conc`, migrated and seeded once, because the workers need committed data.

| Race | Asserted |
|---|---|
| 8 registers, 1 can each, 5 cans in 2 batches | exactly 5 succeed, 3 are told there is no stock, stock 0, cost consumed exactly (3 × 7,001 + 2 × 7,003 = 35,009), reconciliation clean |
| 6 online checkouts, 3 units | exactly 3 succeed and reserve, 3 refused, available 0 |
| The same checkout key from 6 clients, online and POS together | one order each, one POS payment, stock consistent, **no client sees a raw error** |
| 6 payments of 30,000 on a 100,000 order | exactly 3 succeed, 90,000 paid, 3 refused as over-payment; the same payment key from 4 clients → one payment, no raw error |
| 6 repayments of 100,000 on 300,000 of debt | exactly 3 succeed, balance 0, 3 refused; the same repayment key from 4 clients → one repayment |
| Cancel vs ship of 4 orders at once | each order ends consistently, stock matches the final statuses (bug 6) |
| Repay vs cancel of 4 credit orders at once | no deadlock, balances 0, refund = what was actually paid |

Every race is followed by the whole-database reconciliation, and every worker error is classified (business code, raw error, deadlock). **The first version of these races produced InnoDB deadlocks (error 1213) in 5 of the 7 races** — see bugs 3 and 6. After the fixes there are none in the final run recorded in §9.

## 7. Bugs found and fixed

Each was reproduced by a test before it was fixed; the test is named in the last column.

| # | Symptom | Root cause and fix | Files | Test |
|---|---|---|---|---|
| 1 | **Cancelling a POS credit order left the customer's debt in the ledger** (balance 200,000 and 150,000 in the two scenarios) although goods came back and the paid part was refunded; the dashboard and the debt report kept the receivable. | Nothing closed the order's receivable on cancellation. New `CreditLedger::cancelOrderDebt()`: under the credit-account lock it posts an `ADJUSTMENT` row (−outstanding) allocated to the order's debt, settles the debt, sets the order's `debt_status` to SETTLED without adding to `paid_amount`. `OrderWorkflowCoordinator::cancelOrder` calls it first (credit account, then order row: the same lock order as a repayment). Money already paid/repaid is refunded as before. | `CreditLedger.php`, `CreditService.php`, `OrderWorkflowCoordinator.php` | `test_cancelling_a_credit_order_…`, `test_cancelling_a_partly_repaid_credit_order_…`, `test_repayment_racing_with_cancelling_…` |
| 2 | **Repaying twice with the same idempotency key reduced the debt twice** but recorded the money once (the payment replayed, the ledger row did not). | `recordRepayment` now records the (idempotent) payment first and, if that payment already has its ledger row, returns it without applying anything or raising an event. | `CreditService.php` | `test_repaying_the_same_idempotency_key_twice_…`, concurrency "same repayment key" |
| 3 | **Deadlock (SQLSTATE 40001) whenever two orders or payments were created at the same time** — every concurrent checkout was a candidate (6 of 8 registers, 4 of 6 online checkouts failed in the first run). | `SequenceGenerator` did `INSERT IGNORE` (takes a *shared* lock on the existing counter row) then `SELECT … FOR UPDATE` (upgrades to exclusive): two transactions holding the shared lock deadlock. Replaced by one `INSERT … ON DUPLICATE KEY UPDATE last_number = last_number + 1` followed by a locking read, so the exclusive lock is taken at once. | `app/Shared/Sequences/SequenceGenerator.php` | all races in §6; `DatabaseFoundationTest` (sequence format) still passes |
| 4 | **A 64-character idempotency key aborted checkout with "Data too long"** (the forms accept 64, the derived `RES-`/`GW-`/`-P0` keys need up to 68). | `IdempotencyKeys::derive()` builds the derived key from a hash when it would not fit; used by the online and POS actions. | `Sales/Support/IdempotencyKeys.php`, `PlaceOnlineOrderAction.php`, `PlacePosOrderAction.php` | `test_overlong_idempotency_keys_…` |
| 5 | **Two lines of the same product in one order: all stock allocations and the whole cost were attached to the first line**, the second line had none and cost 0. Order total COGS was right, per-line / per-product COGS and the "Σ allocations = quantity" invariant were not. | `recordItemAllocations` handed *all* of a unit's pieces to the first line of that unit. Pieces are now consumed line by line in line order; a piece spanning two lines is split with its cost to the đồng. | `Order/Services/OrderService.php` | `test_two_lines_of_the_same_unit_…`, `test_a_piece_spanning_two_lines_…`, rounding test |
| 6 | **Deadlock between cancelling/shipping one order and any other order of the same product**, and between returning stock and selling it. | Lock order violated the documented order (stock row → batch balance): `release()` and `issueReserved()` locked the order's reservations first and the stock row second, `returnToStock()` the balance first. Now stock row → reservations → balance everywhere. A second variant showed up in the final run: `OrderService::cancelOrder` read the order's allocations with `FOR UPDATE`, which gap-locks the end of `order_item_allocations` and blocked a shipment inserting allocations while holding the stock lock (confirmed in the InnoDB deadlock trace). It is now a plain read taken after the order row lock. | `Inventory/Services/StockAllocationService.php`, `Order/Services/OrderService.php` | "cancel racing with shipping" |
| 7 | **Double-submitted checkout / payment at the same instant returned a raw unique-key error** (HTTP 500) to the second client instead of the first client's result. Nothing was duplicated. | The loser of the race hits the unique idempotency key after the winner commits; it now returns the winner's order / payment. | `PlaceOnlineOrderAction.php`, `PlacePosOrderAction.php`, `PaymentService.php` | "same checkout key from 6 clients", "same payment key from 4 clients" |

While fixing bug 1 the first version read the order before taking its lock inside the cancellation transaction; the concurrency test showed that fixed the transaction's snapshot and lost a concurrent shipment's allocations (8 units vanished from stock). The read now happens before the transaction and the allocations are read with a locking (current) read. This is recorded because the same trap exists for any new code that reads before locking inside a transaction on MySQL's default REPEATABLE READ.

## 8. Findings not fixed (known issues and observations)

| Finding | Impact |
|---|---|
| `StockQuery::availability()` counts expired and blocked batches as available, so the storefront/POS quote says "in stock" and the allocator then refuses with `inventory.insufficient_stock`. Proven by `test_fefo_…` (13 on hand, 3 sellable). | A customer or cashier can see a quantity that cannot be sold; nothing is oversold or corrupted, the order is refused cleanly and atomically. Needs a product decision (what the number shown should mean). |
| A reserved batch that expires before the order ships makes `issueReserved` fail with `inventory.batch_expired`. | Operator must cancel (release works) or adjust; correct for food safety, but there is no hand-off to another batch. |
| `reserve()` stores the idempotency key on the first reservation row only, so a replay returns only that row's piece (by code reading; the only caller ignores the return value). | Latent. |
| Reversing a debt repayment (`CreditLedger::reverse`) does not touch the `payments` row, so "collected from debt" keeps counting the money. | Design choice; the doc says a refund obligation records the money going back. The reports follow the payments table. |
| `docs/credit-management.md` §8 describes cancellation only before hand-over and returns via `order_returns`, which do not exist yet. The new `cancelOrderDebt` behaviour is documented here only (this task was not allowed to edit other docs). | Documentation to be merged by the owner of that file. |
| `CHECK` / lock results are from MariaDB 10.4 (see §1). | Re-run on MySQL 8. `VALUES(updated_at)` in the sequence upsert is deprecated (not removed) in MySQL 8.0.20+ and logs a warning there. |
| Returns after a completed online order, partial returns and `orders.returned_amount` have no workflow yet (Phase 10 known limitation), so they cannot be validated. | Out of scope; revenue by return period is untested because it cannot happen. |
| `ReportTest` has 3 failures (`403` expected, `429` received) while another Phase 12 area changes rate limiting. Not caused by this work: they failed identically before any change here. | Owned by the security work. |

## 9. Results

Final run (`DB_DATABASE=taphoa_test_qa`, MariaDB 10.4.32): `tests/Feature/Qa` + Foundation + Sales + Inventory + POS + PaymentGateway + BankTransfer + Promotion = **102 passed, 868 assertions, 0 failed, 0 skipped**, 256 s. It includes the 8 financial, 13 inventory and 7 multi-process tests of this document. Pint and PHPStan (level 6) are clean on every changed file.

Not re-run in that set: the Report suite (3 pre-existing failures, HTTP 429 from rate limiting added by the security work, unrelated to this QA) and the other modules. The races are probabilistic: a pass shows these interleavings broke nothing, not that none can.
