# Online Checkout Workflow (Phase 9)

Online checkout (`CheckoutController`, `GET/POST /thanh-toan`) delegates all order creation, inventory reservation, and payment initiation to the shared Phase 7 `SaleCheckout` (`PlaceOnlineOrderAction`) and `PaymentProcessor` services.

## 1. Checkout Flow
1. **Authentication & Cart Check:** Customer must be authenticated (`auth:customer`, `active.account`) with a non-empty persistent cart.
2. **Authoritative Server Recalculation:** `CartService` and `SaleQuoteService` resolve unit prices from `PricingService` and validate stock via `StockQuery` — frontend prices are never trusted.
3. **Fulfilment & Shipping:** Supports `DELIVERY` (requires recipient name, phone, address) and `PICKUP`. Shipping fee uses `shipping.flat_fee` and `shipping.free_threshold` settings.
4. **Promotions:** Optional promo code validated by `PromotionService::calculateDiscount()` against active dates and `min_order_amount`.
5. **Payment Methods:**
   - `COD`: `PENDING` order, `RESERVED` stock, `UNPAID` payment status.
   - `BANK_TRANSFER`: `PENDING` order, `RESERVED` stock, `UNPAID` until staff confirms transfer.
   - `MOMO` / `ZALOPAY`: `PENDING` order, `RESERVED` stock, creates `PENDING` `Payment` + `PaymentGatewayTransaction` (`merchant_ref`) settled asynchronously via verified IPN webhook (`POST /webhooks/payments/{gateway}/ipn`).
   - `CREDIT`: Allowed **only** when `customers.credit_enabled = true`; posts debt upon `COMPLETED` hand-over.
6. **Idempotency & Cart Clear:** Uses `idempotency_key` to prevent duplicate order submission and clears the customer's persistent cart upon success.
