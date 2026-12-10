# Payment Lifecycle

How money is requested, received, recorded, retried and refunded. Business rules: [business-rules.md](business-rules.md) §10–11. Diagrams: [business-workflows.md](business-workflows.md) §4, [architecture-diagrams/05-payment-callback-sequence.md](architecture-diagrams/05-payment-callback-sequence.md).

## 1. Concepts

| Concept | Table | Meaning |
|---|---|---|
| Payment method | `payment_methods` | CASH, BANK_TRANSFER, MOMO, ZALOPAY, with switches per channel |
| Payment | `payments` | One attempt to move real money. `direction` IN/OUT, `purpose` ORDER_PAYMENT / DEBT_REPAYMENT / REFUND |
| Gateway transaction | `payment_gateway_transactions` | A request to MoMo/ZaloPay for one payment |
| Gateway callback | `payment_gateway_callbacks` | Raw IPN log, processed once |
| Refund | `refunds` | Money owed back; fulfilled by OUT payments |

Not payments: an amount put on credit (see [credit-management.md](credit-management.md)), and "COD" (it is the *arrangement* `orders.payment_method_code = COD`; the money is a CASH payment recorded when collected).

## 2. Payment states

```
PENDING ──► SUCCEEDED      (valid callback, or staff confirms)
        ├─► FAILED         (gateway reports failure)
        ├─► CANCELLED      (customer aborts, or order cancelled)
        └─► EXPIRED        (deadline passed)
```

- Cash and confirmed transfers are inserted directly as `SUCCEEDED`.
- A row changes state at most once and only from `PENDING`. A `SUCCEEDED` row is never updated or deleted.
- Only `SUCCEEDED` rows affect `orders.paid_amount`, shift cash and reports.

## 3. Flows by method

### 3.1 Cash (POS, pick-up, COD collection)

Inserted as `SUCCEEDED` inside the POS checkout transaction, or by staff on the order page (`payment.record`). `amount` is what is applied to the order; `tendered_amount` and `change_amount` are informational. Linked to the open `pos_shifts` row when taken at the counter.

### 3.2 Bank transfer

1. The customer sees the store's account, a VietQR code and the transfer content (the order code).
2. No payment row is created yet; the order is `UNPAID`.
3. Staff checks the bank statement and records the payment (`payment.confirm_transfer`) with the bank reference → inserted as `SUCCEEDED`.

At POS the cashier confirms the transfer on the spot the same way.

### 3.3 MoMo / ZaloPay (gateway)

1. Order placement creates a `payments` row `PENDING` and a `payment_gateway_transactions` row with a unique `merchant_ref`; `orders.payment_expires_at` is set.
2. The gateway adapter sends a signed create request and stores the response (`pay_url`).
3. The customer is redirected or shown a QR.
4. The gateway calls our IPN endpoint → §4.
5. The customer returns to the result page, which only *reads* the payment status. The return URL is never proof of payment.
6. If no callback arrives, a scheduled job queries the gateway for pending transactions before their expiry and applies the same processing.
7. Retry: the customer may start a new attempt while the order is `PENDING` and unexpired → the old attempt is `CANCELLED`, a new payment and gateway transaction are created.

The gateway is behind one interface (`PaymentGateway`: create, verify callback, query, refund). Adding or disabling a provider does not touch Sales or Order.

## 4. Callback processing

Endpoint without session or CSRF, rate-limited, restricted to POST.

| # | Step | Outcome on failure |
|---|---|---|
| 1 | Store the raw payload in `payment_gateway_callbacks` with `payload_hash`. The unique key (`gateway`, `payload_hash`) makes an identical repeat detectable | Duplicate → acknowledge success, stop |
| 2 | Verify the signature with the gateway secret | `REJECTED`, respond with the gateway's error code, log |
| 3 | Find the gateway transaction by `merchant_ref` | `REJECTED` (unknown reference) |
| 4 | Begin transaction; lock the order, then the payment row | — |
| 5 | If the payment is no longer `PENDING` → already processed | Mark callback `DUPLICATE`, acknowledge |
| 6 | Compare the confirmed amount with `payments.amount` | Mismatch → payment stays `PENDING`, callback `REJECTED`, admin alert for manual review |
| 7 | Success result: payment → `SUCCEEDED`, `paid_at`, `business_date`, `reference_no`; gateway transaction → `SUCCEEDED` | — |
| 8 | Update the order through the order port: `paid_amount`, `payment_status` | — |
| 9 | If the order is already `CANCELLED` (late payment): create a `refunds` row (OVERPAYMENT) | — |
| 10 | Commit; mark callback `PROCESSED`; respond with the gateway's success acknowledgement | Any exception → rollback, respond failure so the gateway retries |

After commit: `PaymentSucceeded`, and `OrderPaid` when the order became fully paid.

## 5. Posting money to an order

Every succeeded IN payment with an `order_id` runs the same action inside its transaction:

1. Lock the order row.
2. Reject if `amount` exceeds the amount still due (`grand_total − returned_amount − (paid_amount − refunded_amount)`), except cash at POS where the excess is change and only the due part is recorded.
3. `paid_amount += amount`; recompute `payment_status` (formula in [financial-calculations.md](financial-calculations.md) §8).
4. If the status became `PAID`, raise `OrderPaid` after commit.

Debt repayments reach the same action through the Credit module, once per order they are allocated to.

## 6. Partial and mixed payments

- An order may have any number of succeeded payments, each with its own method and time.
- POS checkout accepts a list of payments (e.g. 300,000 cash + 200,000 transfer). All are posted in the checkout transaction. The remainder must be zero or go to credit.
- Online checkout offers one arrangement for the full amount. Staff may record partial payments on an order afterwards.
- `payment_status` is `PARTIALLY_PAID` until the due amount is covered.

## 7. Refunds

Money goes back in two steps so the obligation is visible before the cash moves.

| Step | Detail |
|---|---|
| Obligation | A `refunds` row is created automatically by a cancellation with money received, a return whose value exceeds the outstanding debt, or a late/over payment. `status = PENDING`, `amount` = owed |
| Pay-out | Staff (`payment.refund`) records an `OUT` payment: method, amount ≤ remaining, reference, `refund_id`, optional `original_payment_id`. Inserted as `SUCCEEDED` |
| Order | `refunded_amount += amount`; `payment_status` recomputed |
| Refund | `refunded_amount += amount`; `COMPLETED` when fully paid out |
| Cash drawer | A cash refund at the counter is linked to the open shift |

Gateway refunds are made by staff in the provider's portal and then recorded here with the provider's reference (`request_type = REFUND` on the gateway transaction when done by API in the future). A refund row may be `CANCELLED` with a reason if it was raised in error.

## 8. Idempotency

| Risk | Protection |
|---|---|
| Double click / network retry on "record payment" or POS checkout | Client key → `idempotency_keys` (scope + key, request hash) and unique `payments.idempotency_key` |
| Gateway sends the same IPN several times | Unique (`gateway`, `payload_hash`); payment state checked under lock |
| Gateway sends a different message for an already settled payment | State check under lock: only `PENDING` can change |
| Two staff confirm the same transfer | Order lock + due-amount check; the second attempt is rejected as overpayment. Bank `reference_no` is indexed and a repeated reference warns the user |
| Customer opens two payment attempts | One `PENDING` gateway payment per order at a time; starting a new one cancels the previous |

## 9. Reporting dates

`paid_at` is the moment money moved; `business_date` is its date and is what cash reports group by. A transfer confirmed today for money that arrived yesterday may be given yesterday's `paid_at` by the staff member (within a configurable back-dating limit, audited).

## 10. Events

| Event | When | Listeners |
|---|---|---|
| `PaymentSucceeded` | IN payment posted | Receipt email (online); summaries |
| `PaymentFailed` | Gateway failure/expiry | Customer notice with retry link |
| `OrderPaid` | Order fully paid | **Admin notification by Zalo and email**, in-app notification |
| `RefundRequired` | Refund obligation created | Admin in-app notification |
| `RefundCompleted` | Refund fully paid out | Customer email |

Notification delivery is deduplicated by `notification_logs.dedupe_key`, so a retried job cannot notify twice.

## 11. Security

- Gateway secrets are stored encrypted (`settings.is_encrypted`) and never logged; payloads are stored with secrets removed.
- Signature verification uses constant-time comparison.
- Amount and currency are always taken from our own records, never from the browser.
- The callback endpoint does not reveal whether a reference exists.
- Card data is never handled: all gateway payments happen on the provider's pages.

## 12. Permissions

`payment.view`, `payment.record`, `payment.confirm_transfer`, `payment.refund`, `payment.cancel_refund`, `payment.backdate`, `payment.export`, `pos.shift.open`, `pos.shift.close`, `pos.cash_movement`.
