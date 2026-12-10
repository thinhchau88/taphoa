# POS Management (Phase 8)

Fast, AJAX-powered Point-of-Sale system (`App\Modules\POS`) built on the shared Phase 7 `Sales`, `Order`, `Payment`, and `Credit` core.

## 1. Architecture & Shared Core
- **No separate POS order schema:** Every POS sale writes to `orders` (`channel = POS`, `created_by_admin_id = <cashier>`), `order_items`, `order_item_allocations`, `payments`, and (when applicable) `customer_credit_accounts`/`customer_debts` via `SaleCheckout::placePosOrder()`.
- **Services (`App\Modules\POS\Services`):**
  - `PosCatalogService`: Searches active POS-sellable units by product name, SKU, exact barcode (`ProductCatalog::findByBarcode()`), or category, resolving customer-specific pricing via `PriceResolver` and available stock via `StockQuery`.
  - `PosCustomerService`: Searches registered customers by name/phone, includes the walk-in customer, and displays customer group, effective price list, credit eligibility, and current outstanding debt (`CreditLedger`).
  - `PosCartService`: Session-backed cart (`pos.cart`) where every add/update/remove/customer-switch/discount recalculates totals on the server via `SaleCheckout::quote()` (`PricingService`). Never duplicates price calculation in controllers or JavaScript.
  - `PosCheckoutService`: Validates cart and payment split (`CASH`, `BANK_TRANSFER`, `MOMO`, `ZALOPAY`, `CREDIT`), enforces `pos.discount` permission on manual discounts, calls `SaleCheckout::placePosOrder()`, and clears the cart.
  - `PosOrderHistoryService`: Lists POS orders with code/customer/date/payment filters, prepares printable receipt data from `SettingReader` + `OrderDirectory` + `PaymentProcessor`.

## 2. Pricing, Discounts & Credit Rules
- Walk-in customers always receive `RETAIL` pricing and are blocked from `CREDIT` (`sales.walk_in_credit_forbidden`).
- Switching customers or updating quantities automatically recalculates customer-group pricing and quantity tiers on the server.
- Manual line/order discounts require `pos.discount` permission (`403 Forbidden` / `pos.discount_unauthorized` otherwise).

## 3. Terminal UI, Printable Receipt & Order History
- **POS Terminal (`GET /pos`):** Tabler-consistent split screen with live AJAX product search/barcode scan, category filter, product grid (price + available stock badge), customer selector with group/price-list/debt display, interactive cart, split/partial/credit payment inputs, and instant receipt link.
- **Printable Receipt (`GET /pos/orders/{orderId}/receipt`):** 80mm-friendly thermal/A5 browser print layout (`@media print`) showing store info, order code, date/time, cashier, customer, line items, quantities, unit prices, discounts, total, paid amount, outstanding/credit amount, and payment methods.
- **POS Order History (`GET /pos/orders`, `GET /pos/orders/{orderId}`, `POST /pos/orders/{orderId}/cancel`):** Search by code/customer, filter by date & payment status, reprint receipts, and cancel POS orders (requires `order.cancel` permission; restores issued batch stock via `StockAllocator::returnToStock()`).
