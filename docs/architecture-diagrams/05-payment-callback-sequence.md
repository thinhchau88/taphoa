# Gateway Callback (IPN)

Idempotent, signature-checked processing of a MoMo/ZaloPay notification. Step detail: [../payment-lifecycle.md](../payment-lifecycle.md) §4.

```mermaid
sequenceDiagram
    autonumber
    participant G as Gateway
    participant W as Webhook controller
    participant Py as Payment service
    participant Ad as Gateway adapter
    participant Or as Order (OrderPaymentPort)
    participant DB as MySQL
    participant Q as Queue
    actor A as Admin

    G->>W: POST callback
    W->>Py: handleCallback(gateway, raw payload)
    Py->>DB: insert callback log (gateway, payload hash)
    alt same payload seen before
        DB-->>Py: duplicate key
        Py-->>W: acknowledge OK
    else new callback
        Py->>Ad: verifySignature(payload)
        alt invalid signature or unknown reference
            Py->>DB: callback REJECTED
            Py-->>W: reject
        else valid
            Py->>DB: BEGIN
            Py->>DB: lock order, lock payment
            alt payment not PENDING
                Py->>DB: callback DUPLICATE, COMMIT
                Py-->>W: acknowledge OK
            else amount mismatch
                Py->>DB: callback REJECTED, COMMIT
                Py--)Q: alert admin - manual review
                Py-->>W: reject
            else success
                Py->>DB: payment SUCCEEDED, gateway transaction SUCCEEDED
                Py->>Or: applyPayment(order, amount)
                Or->>DB: paid amount, payment status
                opt order already cancelled
                    Py->>DB: refund obligation
                end
                Py->>DB: callback PROCESSED, COMMIT
                Py-->>W: acknowledge OK
                Py--)Q: PaymentSucceeded, OrderPaid
            end
        end
    end
    W-->>G: gateway-specific response
    Q--)A: Zalo message and email - order paid
```

Notes:

- The browser return page only displays the stored payment status; it never changes it.
- If the gateway never calls back, the scheduled "query pending transactions" job runs the same success branch using the provider's query API.
- The admin notification is deduplicated by `notification_logs.dedupe_key`, so a retried job sends one Zalo message and one email.
