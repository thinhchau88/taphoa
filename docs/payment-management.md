# Payment Management (Phase 7)

Provider-independent payment core (`App\Modules\Payment`).

## 1. Supported Methods
Seeded in `payment_methods` via `PaymentMethodSeeder`:
- `CASH` (POS / counter / COD collection)
- `COD` (Online arrangement; cash payment recorded when collected)
- `BANK_TRANSFER` (Online / POS)
- `MOMO` (Gateway)
- `ZALOPAY` (Gateway)
- `CREDIT` (Credit arrangement; receivables managed in `Credit` ledger, not `payments`)

## 2. Core Entities
- `payments`: Every payment attempt (`direction`: `IN`/`OUT`, `purpose`: `ORDER_PAYMENT`/`DEBT_REPAYMENT`/`REFUND`, `status`: `PENDING`/`SUCCEEDED`/`FAILED`/`CANCELLED`/`EXPIRED`). Only `SUCCEEDED` rows affect `orders.paid_amount`.
- `payment_gateway_transactions`: Gateway requests with unique `merchant_ref` and `gateway_trans_id`.
- `payment_gateway_callbacks`: Raw IPN log with unique `(gateway, payload_hash)`.
- `refunds`: Refund obligations (`CANCELLATION`, `RETURN`, `OVERPAYMENT`) fulfilled by `OUT` payout payments.

## 3. Payment Security & Gateway Interfaces
- Interfaces: `PaymentGateway`, `SignatureVerifier` (`HmacSignatureVerifier` using `hash_hmac('sha256', ...)` + `hash_equals()`), `GatewayCallbackHandler`.
- **Browser redirects are never authoritative:** Only verified server-to-server IPN callbacks (`POST /webhooks/payments/{gateway}/ipn`) settle gateway payments.
- **Duplicate & spoof protection:** `payload_hash = sha256(json_payload + '|' + signature)` prevents spoofs with invalid signatures from blocking legitimate callbacks, while identical repeats and already-settled payments are safely marked `DUPLICATE` under `SELECT ... FOR UPDATE`.
- **No fake gateway success:** `MomoGateway` and `ZaloPayGateway` require configured credentials (`BusinessException` if unconfigured).
