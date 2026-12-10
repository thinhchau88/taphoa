# Financial Workflows (Phase 7)

## 1. Order Financial Invariants
- `due_total = grand_total - returned_amount`
- `net_paid = paid_amount - refunded_amount`
- `outstanding_amount = max(0, due_total - net_paid)`
- Overpayment beyond `outstanding_amount` is rejected under `SELECT ... FOR UPDATE` row lock (`order.payment_exceeds_outstanding`).
- Total refunded amount cannot exceed `paid_amount` (`order.refund_exceeds_paid`).

## 2. Partial & Mixed Payments
- POS orders accept zero, one, or multiple tendered payments (e.g., `CASH` + `BANK_TRANSFER`). Any unpaid remainder requires a non-walk-in customer with `credit_enabled = true` and posts a `DEBIT` to the credit ledger.
- Online orders allow staff to record partial or full payments (`CASH`, `BANK_TRANSFER`) in admin, keeping `status` and `payment_status` independent.

## 3. Credit & Debt Collection Workflow
- **No credit limit:** `credit_enabled` is the only gate; orders are never blocked based on existing debt balance. Walk-in customers can never purchase on credit.
- **Debt posting (`DEBIT`):** Triggered at POS checkout for unpaid remainders, or when an online `CREDIT` order transitions to `COMPLETED`.
- **Debt collection (`CREDIT`):** Creates a `Payment` with `purpose = DEBT_REPAYMENT` (never `ORDER_PAYMENT`, never creates additional sales revenue), writes an immutable `CreditTransaction` (`CREDIT`), allocates to `customer_debts` (selected or oldest-first), and updates affected `orders.paid_amount`, `payment_status`, and `debt_status`.
- **Adjustments & Reversals:** Require authorized admin permissions (`credit.adjust`, `credit.reverse`), mandatory reason, and `AuditLogger` trail. Posted `credit_transactions` are never edited or deleted; reversals are allowed at most once per transaction via unique `reverses_transaction_id`.
