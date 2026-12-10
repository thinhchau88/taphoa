# Credit Management (Customer Debt)

How selling on credit ("bán nợ") is recorded, repaid, corrected and reported. Business rules: [business-rules.md](business-rules.md) §12. Diagram: [business-workflows.md](business-workflows.md) §6.

## 1. Principles

1. **No credit limit** (confirmed). The only gate is `customers.credit_enabled`, switched by an admin with the `credit.enable_customer` permission. The walk-in customer can never be enabled.
2. **Credit is not a payment.** No `payments` row is created for an amount put on credit. Debt lives only in the credit ledger.
3. **Debt starts at hand-over.** POS: at checkout. Online: when the order becomes `COMPLETED`. An unpaid order that has not been handed over is not debt.
4. **The ledger is immutable.** Every change of a balance is a new `credit_transactions` row. Mistakes are fixed by a reversal row, never by editing.
5. **Every reduction is allocated.** Each repayment, return credit or write-off is tied to specific receivables through `credit_allocations`, so "which order is still unpaid" always has an exact answer.

## 2. Data model

| Table | Role |
|---|---|
| `customer_credit_accounts` | One per credit customer. `balance` = current debt (projection). Created the first time credit is enabled or a debt is posted. Its row is the lock for all debt operations of the customer. |
| `credit_transactions` | The ledger. Signed `amount` (+ increases debt), `balance_after`, per-account gapless `sequence_no`, links to the order, payment or return that caused it. |
| `customer_debts` | Open items: one receivable per order sold on credit (plus opening balances and manual increases, which have no order), with `original_amount`, `settled_amount`, generated `outstanding_amount`, status and `opened_at` for ageing. |
| `credit_allocations` | Which ledger row reduced which receivable, and by how much. |

Invariants (checked by constraints and by reconciliation):

```
account.balance              = Σ credit_transactions.amount            (per account)
account.balance              = Σ customer_debts.outstanding_amount     (status OPEN, per account)
debt.settled_amount          = Σ credit_allocations.amount             (per receivable)
0 ≤ debt.settled_amount ≤ debt.original_amount
account.balance ≥ 0
```

## 3. Transaction types

| Type | Sign | Created by | Linked to | Allocation |
|---|---|---|---|---|
| `ORDER_CHARGE` | + | Sale completed with an amount on credit | `order_id` | Opens a `customer_debts` row |
| `PAYMENT` | − | Staff records a repayment | `payment_id` | To one or more receivables |
| `RETURN_CREDIT` | − | Return of goods from an order with outstanding debt | `order_return_id` | To that order's receivable |
| `ADJUSTMENT_INCREASE` | + | Opening balance or manual correction (permission + reason) | — | Opens a new receivable without an order (§6) |
| `ADJUSTMENT_DECREASE` | − | Manual correction (permission + reason) | — | To chosen receivables |
| `WRITE_OFF` | − | Uncollectable debt (permission + reason) | — | To chosen receivables, which become `WRITTEN_OFF` |
| `REVERSAL` | opposite of the original | Cancelling a wrong ledger row | `reverses_transaction_id` | Negated copies of the original's allocations |

## 4. Posting a debt

Trigger: POS checkout with an unpaid remainder, or completion of an online order whose arrangement is credit (or an explicit, permissioned "convert the unpaid remainder to debt" on a delivered COD order).

Preconditions: customer is not the walk-in customer; `credit_enabled = 1`; customer status ACTIVE; the order has no receivable yet (`customer_debts.order_id` is unique).

Inside the sale/completion transaction:

1. Lock the customer's `customer_credit_accounts` row (create it if missing).
2. `amount = grand_total − (paid_amount − refunded_amount)`; must be > 0.
3. Insert `credit_transactions` (`ORDER_CHARGE`, `+amount`, `sequence_no = last + 1`, `balance_after`).
4. Insert `customer_debts` (`original_amount = amount`, `OPEN`, `opened_at = now`).
5. Update the account: `balance`, `total_charged`, `last_sequence_no`, `last_transaction_at`.
6. Update the order: `credit_amount = amount`, `debt_status = OUTSTANDING`.

After commit: event `DebtPosted`.

## 5. Recording a repayment

Screen: customer debt page → "Record repayment". Permission `credit.record_payment`. Input: amount, payment method, optional reference, optional choice of orders.

One transaction:

1. Idempotency check on the request key.
2. Lock the credit account, then the customer's `OPEN` receivables in `id` order.
3. Validate `0 < amount ≤ balance` (no overpayment; the system holds no customer credit).
4. Create a `payments` row: `direction = IN`, `purpose = DEBT_REPAYMENT`, `order_id = NULL`, `status = SUCCEEDED`, `business_date = today`.
5. Insert `credit_transactions` (`PAYMENT`, `−amount`, linked to the payment).
6. Allocate: to the orders the user picked, otherwise **oldest first** by `opened_at`. For each receivable touched: insert `credit_allocations`, raise `settled_amount`; if it reaches `original_amount` set `SETTLED` and `settled_at`.
7. For each affected order (through the order port): `paid_amount += allocated`, recompute `payment_status`; `debt_status = SETTLED` when its receivable is settled.
8. Update the account balance and totals.

After commit: event `DebtRepaymentRecorded` (receipt print, in-app notice).

The repayment appears in cash reports as *collected from debt*. It never touches revenue.

A repayment made at the POS counter uses the same use case and is linked to the open shift so the cash drawer balances.

## 6. Adjustments

Used for genuine corrections that are not tied to a document — for example migrating an opening debt, or fixing an amount agreed with the customer. Permission `credit.adjust`; reason mandatory; written to `audit_logs`.

- **Decrease**: ledger row `ADJUSTMENT_DECREASE` (−), allocated to chosen receivables like a repayment, but with no `payments` row. It is not cash and not revenue.
- **Increase**: ledger row `ADJUSTMENT_INCREASE` (+). Because every positive balance must sit on a receivable, an increase opens a new `customer_debts` row with no order: `source_type = OPENING_BALANCE` for debt carried over when the system goes live, or `ADJUSTMENT` for a manual correction. It is not revenue. Increasing the receivable of an existing order is not offered: the correct tool is reversing the wrong row.

## 7. Reversal

For a ledger row posted in error (wrong customer, wrong amount). Permission `credit.reverse`; reason mandatory.

1. Lock the account and the receivables the original row was allocated to.
2. Insert a `REVERSAL` row with the opposite amount and `reverses_transaction_id = original.id` (unique: a row can be reversed once; a reversal cannot be reversed — post a new correct row instead).
3. Insert `credit_allocations` rows with negated amounts; lower `settled_amount`; reopen receivables that were settled.
4. If the original was a `PAYMENT`, the linked `payments` row is not edited: a refund obligation and an `OUT` payment record the money going back (or, when the cash was simply booked to the wrong customer, a new repayment is recorded for the right one).
5. Update affected orders' `paid_amount`, `payment_status`, `debt_status`.

`ORDER_CHARGE` rows are not reversed by hand; they are undone by the business event that removes the debt — a return (§8).

## 8. Returns and cancellations

- **Cancellation before hand-over**: no debt exists yet, so nothing happens in the ledger.
- **Return after hand-over** (`order_returns` completed): the value of returned goods first reduces the order's receivable.

```
credit_reduction = min(goods_amount, receivable.outstanding_amount)
refund_amount    = goods_amount − credit_reduction
```

  A `RETURN_CREDIT` row (−`credit_reduction`) is posted and allocated to that receivable. Only `refund_amount`, if any, becomes a money refund. This prevents refunding cash for goods that were never paid for.

## 9. Write-off

Permission `credit.write_off`; reason mandatory; audited. Ledger row `WRITE_OFF` (−) allocated to the chosen receivables, which get status `WRITTEN_OFF`; the orders get `debt_status = WRITTEN_OFF` and keep their unpaid `payment_status`. The amount is reported as bad debt, separate from revenue and from gross profit. If the customer pays later, the write-off is reversed and a normal repayment is recorded.

## 10. Status of an order's debt

| `orders.debt_status` | Meaning |
|---|---|
| `NONE` | Nothing was put on credit. |
| `OUTSTANDING` | Receivable open with `outstanding_amount > 0`. |
| `SETTLED` | Receivable fully reduced by repayments and/or return credits. |
| `WRITTEN_OFF` | Remaining amount written off. |

## 11. Concurrency

- Every debt operation locks the customer's `customer_credit_accounts` row first; all operations for one customer are therefore serial, which keeps `sequence_no` gapless and `balance_after` correct.
- When an order is also locked, the order comes first (global lock order in [database-design.md](database-design.md) §8).
- Two cashiers recording the same repayment are stopped by the idempotency key; two different repayments queue on the account lock, and the second is validated against the reduced balance.

## 12. Rules for the customer record

- A customer with a non-zero balance cannot be deleted or have credit disabled silently: disabling credit only blocks *new* credit sales; the existing debt stays collectable.
- Changing a customer's group does not affect existing debts.
- Customers see their balance and ledger read-only in their account area; they cannot repay online in this release.

## 13. Reports

| Report | Source |
|---|---|
| Debtor list (balance, oldest open item, last payment) | `customer_credit_accounts`, `customer_debts`, `credit_transactions` |
| Ageing (0–30, 31–60, 61–90, >90 days) | `customer_debts` by `opened_at` |
| Customer statement for a period (opening balance, rows, closing balance) | `credit_transactions` ordered by `sequence_no` |
| Debt created vs collected per period | `credit_transactions` by `type` and `business_date` |
| Write-offs | `credit_transactions` type `WRITE_OFF` |

## 14. Permissions

`credit.view`, `credit.manage`, `credit.enable_customer`, `credit.record_payment`, `credit.adjust`, `credit.reverse`, `credit.write_off`, `credit.export`.

## 15. Phase 7 Implementation Notes

- Implemented in `App\Modules\Credit` (`CreditService` implementing `CreditLedger`, `CreditPolicy`, `CreditController`) with `customer_credit_accounts`, `customer_debts`, `credit_transactions` (`DEBIT`, `CREDIT`, `ADJUSTMENT`, `REVERSAL`, `WRITE_OFF`), and `credit_allocations`.
- Repayments record a `DEBT_REPAYMENT` row in `payments` via `PaymentProcessor` and sync affected orders via `OrderPort` without creating duplicate sales revenue.
