# Testing Guide

## 1. Setup

Tests run with PHPUnit through `php artisan test` against a **separate** database (never the dev/production one).

```sql
CREATE DATABASE taphoa_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

`phpunit.xml` points `DB_DATABASE` at `taphoa_test`. Tests use `RefreshDatabase`, so the first test of a run rebuilds the schema (slow: ~1 minute on XAMPP/MariaDB); the rest are fast. No real network call is made: HTTP goes through `Http::fake()`, mail through `Mail::fake()`, queues through fakes; payment gateway signatures are computed in the tests with dummy keys.

## 2. Commands

| Command | Purpose |
|---|---|
| `php artisan test` | Whole suite |
| `php artisan test --testsuite=Feature` / `--filter=ClassName` | Subset |
| `php artisan test --parallel` | Not recommended on XAMPP; if used, give each process its own DB |
| `DB_DATABASE=other_db php artisan test` | Isolated run (parallel agents/CI jobs must not share one DB) |
| `vendor/bin/pint --test` | Code style (`composer format` to fix) |
| `vendor/bin/phpstan analyse --no-progress` | Larastan level 6 |
| `composer check` | Style + static analysis + tests |

## 3. Layout

| Directory | Content |
|---|---|
| `tests/Unit` | Pure logic: Money, BusinessTime, TextFolder, calculators, enums |
| `tests/Architecture` | `ModuleBoundaryTest` – modules may only talk through Contracts/DTOs/Enums/Events |
| `tests/Feature/<Module>` | HTTP + service tests per module (Auth, Catalog, Pricing, Inventory, Sales, POS, Payment, Credit, Promotion, Report, Notification, AdminManagement …) |
| `tests/Feature/Qa` | Phase 12 financial & inventory reconciliation, concurrency |
| `tests/Feature/Security` | Phase 12 security regressions |
| `tests/Feature/E2E` | Phase 12 end-to-end customer / admin / POS workflows |
| `tests/Feature/Performance` (if present) | Query-count (N+1) guards |

## 4. Conventions

- Build data through the real services/contracts (e.g. `SaleCheckout`, goods receipt), not raw inserts, so that ledgers and projections stay consistent.
- Assert persisted state (totals, stock, ledger rows), not only HTTP status.
- Money is integer VND; compare with exact integers.
- A test that needs real concurrency or a real provider must be marked skipped with an honest reason, never faked.
- Time-dependent tests freeze time with `Carbon::setTestNow()`.

## 5. Manual / sandbox testing (not automated)

| Area | How | Status |
|---|---|---|
| MoMo / ZaloPay | Sandbox credentials in `.env`; create a payment, complete it in the provider sandbox, confirm callback marks it paid | **Not run** (no credentials available) |
| Zalo ZNS | Requires a verified Official Account and approved templates | **Not run** |
| Email | Mailpit/Mailtrap SMTP in `.env` | Manual |
| MySQL 8 | Run the suite on a MySQL 8 server | **Not run** (dev DB is MariaDB 10.4) |
| Visual | `docs/ui-validation.md` | See that file for method and limits |

## 6. Known test environment issues

- Do not run two test processes against the same database simultaneously (the schema is rebuilt, tables vanish under the other process).
- Concurrency tests spawn PHP processes; they need `proc_open` and a free DB connection pool.
- Latest recorded results: see [PROJECT_PROGRESS.md](PROJECT_PROGRESS.md) and the Phase 12 report.
