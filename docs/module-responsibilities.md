# Module Responsibilities

One section per module: what it is responsible for, the tables it owns, the interface it offers to other modules, what it depends on, and the events it raises. This refines the Phase 1 [module-analysis.md](module-analysis.md) with the Phase 2 schema. Class names are indicative; they are fixed when each module is implemented.

**21 business modules + the Shared kernel.** Table ownership totals 82 tables. (Revised in the Phase 2 correction: Inventory now owns unit balances and stock conversions; Product owns unit and conversion-factor configuration.)

| Layer | Modules |
|---|---|
| Channels | Cart, POS (plus storefront/admin controllers inside each module) |
| Orchestration | Sales |
| Commercial core | Order, Payment, Credit, Inventory, Promotion, Pricing |
| Catalogue and parties | Product, Category, Brand, Customer, Supplier, Slider |
| Foundation | Auth, Admin, Role, Setting, Notification, Report, Shared |

---

## Foundation

### Shared (kernel)
- **Responsibility:** building blocks with no business ownership: `Money`, `Quantity`, transaction runner with deadlock retry, lock helpers, idempotency guard, document sequence generator, audit logger, media storage, Vietnamese text folding, base `BusinessException`, cross-module ports.
- **Tables (3):** `audit_logs`, `idempotency_keys`, `document_sequences`.
- **Offers:** `AuditLogger`, `IdempotencyGuard`, `SequenceGenerator`, `TransactionRunner`; ports `OrderPaymentPort`, `OrderDebtPort`.
- **Depends on:** nothing.

### Setting
- **Responsibility:** typed, cached configuration (store profile, shipping rules, payment switches, inventory defaults, receipt texts, notification recipients); static pages.
- **Tables (2):** `settings`, `pages`.
- **Offers:** `SettingReader` (typed getters), `SettingWriter`.
- **Events:** `SettingChanged`.
- **Depends on:** Shared.

### Auth
- **Responsibility:** login, logout, registration entry point, password reset and throttling for the `customer` and `admin` guards; login log.
- **Tables (3):** `admin_password_reset_tokens`, `customer_password_reset_tokens`, `auth_login_logs` (+ framework `sessions`).
- **Offers:** guards and middleware; no service used by business modules.
- **Events:** `CustomerRegistered`, `LoginSucceeded`, `LoginFailed`.
- **Depends on:** Customer (create/find account), Admin (find account).

### Admin
- **Responsibility:** back-office user accounts, own profile, activation; protection of the super admin.
- **Tables (1):** `admins`.
- **Offers:** `AdminDirectory` (name lookups for display and audit).
- **Events:** `AdminCreated`, `AdminDisabled`.
- **Depends on:** Role (assignments), Shared.

### Role
- **Responsibility:** permission catalogue, roles, assignments, gate registration, permission cache.
- **Tables (4):** `roles`, `permissions`, `role_permissions`, `admin_roles`.
- **Offers:** `PermissionChecker` (`can(adminId, code)`), gates used by all policies.
- **Events:** `RolePermissionsChanged`.
- **Depends on:** Shared.

### Notification
- **Responsibility:** deliver messages over email, Zalo and in-app; templates; delivery log, retry and de-duplication. Decides *how* to notify, never *whether* a business action happened.
- **Tables (3):** `notifications`, `notification_templates`, `notification_logs`.
- **Offers:** `Notifier` (`send(event, audience, data)`), channel interface `NotificationChannel` (EmailChannel, ZaloChannel, InAppChannel).
- **Listens to:** `OrderPlaced`, `OrderPaid`, `OrderStatusChanged`, `OrderCancelled`, `RefundRequired`, `CustomerGroupRequested`, `CustomerGroupChanged`, `LowStockDetected`, `BatchNearExpiry`, `BatchExpired`, `DebtRepaymentRecorded`.
- **Depends on:** Setting. No business module depends on it.

### Report
- **Responsibility:** dashboard figures, revenue/profit/inventory/receivable/customer reports, exports, rebuildable summaries, reconciliation checks.
- **Tables (2):** `daily_sales_summaries`, `daily_product_sales_summaries`.
- **Offers:** report query services to its own controllers only.
- **Listens to:** `OrderCompleted`, `OrderReturnCompleted`, `PaymentSucceeded`, `DebtPosted` (mark a day for rebuild).
- **Depends on:** read-only access to other modules' tables through its own query classes (the one allowed exception to table privacy).

---

## Catalogue and parties

### Category
- **Responsibility:** category tree, slugs, materialised path, featured categories for the homepage.
- **Tables (1):** `categories`.
- **Offers:** `CategoryCatalog` (tree, descendants of a category, featured list).
- **Events:** `CategoryChanged`.

### Brand
- **Responsibility:** brands.
- **Tables (1):** `brands`.
- **Offers:** `BrandCatalog`.
- **Events:** `BrandChanged`.

### Product
- **Responsibility:** products, variants, images, attributes and values, shelf-life rules, catalogue search and filtering; **unit configuration**: the units of each variant, their integer conversion factors, the reconciliation basis, per-unit SKU and barcodes, and the purchase/sell/active switches. Enforces: exactly one basis per variant (factor 1); positive integer factors; a factor cannot change once the unit has stock transactions (asks Inventory); a used unit is deactivated, not deleted.
- **Tables (11):** `products`, `product_variants`, `product_variant_units`, `product_barcodes`, `product_images`, `units`, `attributes`, `attribute_values`, `product_attributes`, `product_attribute_values`, `product_variant_attribute_values`.
- **Offers:** `ProductCatalog` — `findSellableUnit(id)`, `findByBarcode(code)`, `search(criteria)`, `describeUnits(ids)` returning `SellableUnitData` (product, variant, unit name and symbol, SKU, conversion factor, is-basis flag, floor price, shelf-life rule, status); `unitsOfVariant(variantId)` for unit pickers and the conversion screen.
- **Events:** `ProductChanged`, `VariantDeactivated`, `VariantUnitChanged`.
- **Depends on:** Category, Brand. Does **not** depend on Pricing or Inventory.

### Customer
- **Responsibility:** customer accounts, the walk-in customer, groups, addresses, wholesale requests and their approval, group history, credit-enabled flag, account status.
- **Tables (5):** `customers`, `customer_groups`, `customer_addresses`, `customer_group_requests`, `customer_group_histories`.
- **Offers:** `CustomerDirectory` — `find(id)`, `walkIn()`, `buyerProfile(id)` returning `BuyerData` (id, name, phone, group id/code, personal price list id, default price list id, credit enabled, status).
- **Events:** `CustomerGroupRequested`, `CustomerGroupChanged`, `CustomerCreditEnabledChanged`.
- **Depends on:** Shared (audit). Reads price-list ids as plain foreign keys; validation of those ids uses Pricing's contract in the admin controller flow.

### Supplier
- **Responsibility:** suppliers and purchase orders.
- **Tables (3):** `suppliers`, `purchase_orders`, `purchase_order_items`.
- **Offers:** `PurchaseOrderPort` — read an order's lines and record received quantities (called by Inventory when a receipt is posted).
- **Events:** `PurchaseOrderPlaced`, `PurchaseOrderReceived`.
- **Depends on:** Product.

### Slider
- **Responsibility:** homepage slides and banner positions with scheduling.
- **Tables (2):** `sliders`, `banners`.
- **Offers:** `StorefrontContent` (active slides, banners by position).
- **Events:** `SliderChanged`.

---

## Commercial core

### Pricing — source of truth for selling prices
- **Responsibility:** price lists, group defaults, price rows with tiers and validity, price history, price resolution with explanation.
- **Tables (2):** `price_lists`, `price_list_items`.
- **Offers:** `PriceResolver` — `resolve(PriceQuery[]) : ResolvedPrice[]` where a query is (selling unit id, quantity, `BuyerData`, time) and the result is (unit price, reference price, list id, price row id, tier, explanation) or *not sellable*; `PriceListDirectory` for admin screens.
- **Events:** `PriceChanged` (unit ids).
- **Depends on:** Product (unit existence), Customer DTO as input. Knows nothing about promotions, stock or orders.
- **Properties:** pure and deterministic; batch-oriented (one query for a whole cart).

### Promotion — source of truth for discounts
- **Responsibility:** coupon and campaign rules, eligibility (period, channel, group, targets, limits), discount calculation, usage recording and reverting.
- **Tables (5):** `promotions`, `coupons`, `promotion_targets`, `promotion_customer_groups`, `promotion_usages`.
- **Offers:** `DiscountCalculator` — `calculate(priced lines, buyer, channel, coupon code) : DiscountResult` (line discounts, order discount, shipping discount, each with its source); `PromotionUsageRecorder` — `apply(orderId, …)`, `revert(orderId)`.
- **Depends on:** Pricing output (as input data), Product (targets).

### Inventory — source of truth for stock quantity and cost
- **Responsibility:** batches and **unit-specific balances**, receipts in any unit, FEFO allocation within the requested unit, reservation, issue, release, return-in, **explicit stock conversion between units and its reversal**, adjustments, write-offs, stock ledger, cost per balance, cost history, alerts (including FEFO advisories and convertible shortages).
- **Tables (14):** `warehouses`, `inventory_batches`, `inventory_batch_balances`, `inventory_stocks`, `inventory_transactions`, `inventory_reservations`, `order_item_allocations`, `goods_receipts`, `goods_receipt_items`, `stock_conversions`, `stock_conversion_items`, `stock_adjustments`, `stock_adjustment_items`, `product_cost_histories`.
- **Offers:**
  - `StockQuery` — `availability(variantUnitIds)`, `sellableQuantity(variantUnitIds)`, `stockByUnit(variantId)` (every unit of a variant, for shortage messages and the conversion screen), `unitHasTransactions(variantUnitId)`.
  - `StockAllocator` — `reserve(orderRef, lines)`, `issueReserved(orderRef)`, `allocateAndIssue(orderRef, lines)`, `release(orderRef)`, `returnToStock(orderRef, returnLines)`; lines are (selling unit, whole quantity) and are allocated in that unit only; each call returns the batches, units and costs involved. A shortage raises `InsufficientUnitStock` carrying the stock of the other units.
  - `StockConverter` — `convert(ConversionRequest)`, `reverse(conversionId, reason)`; idempotent.
- **Events:** `GoodsReceived`, `StockConverted`, `StockAdjusted`, `StockLevelChanged`, `LowStockDetected`, `BatchNearExpiry`, `BatchExpired`.
- **Depends on:** Product (units, factors, shelf-life rules), Supplier (purchase order port). Never calls Order; it receives an opaque order reference (order id, line ids).

### Order — source of truth for what was sold
- **Responsibility:** the order record and snapshots, status machine and history, cancellation rules, returns, document printing data.
- **Tables (6):** `orders`, `order_items`, `order_discounts`, `order_status_histories`, `order_returns`, `order_return_items`.
- **Offers:**
  - `OrderWriter` — `create(OrderDraft) : OrderData` (used only by Sales), `recordIssue(orderId, costs)`.
  - `OrderLifecycle` — status checks and transitions used by Sales.
  - `OrderQuery` — read access for other modules (`OrderData`, `OrderLineData`).
  - Implements ports `OrderPaymentPort` (`applyPayment`, `applyRefund`, `amountDue`) and `OrderDebtPort` (`markDebtPosted`, `markDebtSettled`, `markDebtWrittenOff`).
- **Events:** `OrderPlaced`, `OrderStatusChanged`, `OrderCompleted`, `OrderCancelled`, `OrderPaid`, `OrderReturnCompleted`.
- **Depends on:** Shared. It does not call Inventory, Payment or Credit; Sales coordinates them.

### Payment — source of truth for money received and refunded
- **Responsibility:** payment methods, payment rows, gateway adapters, callback processing, refunds, POS shift cash totals.
- **Tables (5):** `payment_methods`, `payments`, `payment_gateway_transactions`, `payment_gateway_callbacks`, `refunds`.
- **Offers:** `PaymentRecorder` — `recordReceived(…)`, `startGatewayPayment(orderId, method)`, `recordDebtRepayment(…)` (creates the money row for Credit), `requireRefund(…)`, `recordRefundPaid(…)`; `PaymentGateway` interface with MoMo/ZaloPay/… adapters.
- **Events:** `PaymentSucceeded`, `PaymentFailed`, `RefundRequired`, `RefundCompleted`.
- **Depends on:** `OrderPaymentPort` (Shared), Setting. Does not know Credit.

### Credit — source of truth for customer debt
- **Responsibility:** credit accounts, immutable ledger, receivables, repayment allocation, adjustments, reversals, write-offs, ageing.
- **Tables (4):** `customer_credit_accounts`, `credit_transactions`, `customer_debts`, `credit_allocations`.
- **Offers:** `CreditLedger` — `postOrderCharge(orderId, customerId, amount)`, `applyReturnCredit(orderId, returnId, amount)`, `balance(customerId)`; `DebtCollection` — `recordRepayment(…)`, `adjust(…)`, `reverse(…)`, `writeOff(…)`.
- **Events:** `DebtPosted`, `DebtRepaymentRecorded`, `DebtWrittenOff`.
- **Depends on:** Customer (`credit_enabled`), Payment (`recordDebtRepayment`), `OrderDebtPort` and `OrderPaymentPort` (Shared).

---

## Orchestration and channels

### Sales — source of truth for how a sale is calculated and committed
- **Responsibility:** the channel-independent sales engine.
  - `quote(SaleRequest)`: Product → Pricing → Promotion → shipping → stock availability **per selling unit** (with a "convertible from other units" hint when a unit is short); read-only; used by cart, checkout and POS screens.
  - `placeSale(SaleRequest)`: the one transaction that creates an order (steps in order-lifecycle.md §3).
  - Lifecycle use cases that span modules: ship/complete (issue stock, post debt), cancel (release/return stock, revert promotions, raise refund), complete a return.
  - Calculation rules: order of discounts, order-discount allocation, shipping fee, revenue date.
- **Tables:** none.
- **Offers:** `SalesEngine` (`quote`, `placeSale`), `OrderFulfilment` (`ship`, `complete`, `cancel`, `completeReturn`).
- **Depends on:** Product, Customer, Pricing, Promotion, Inventory, Order, Payment, Credit, Setting, Shared.

### Cart
- **Responsibility:** online cart for guests and customers, merge at login, line validation, hand-over to checkout.
- **Tables (2):** `carts`, `cart_items`.
- **Offers:** `CartService` (add, update, remove, clear, merge, `toSaleRequest()`).
- **Depends on:** Product (unit validity), Sales (`quote` for totals).

### POS
- **Responsibility:** cashier interface and its use cases: lookup by barcode/name, unit selection per line, bill handling, parked bills, checkout screen, receipt, shifts and cash movements, today's sales, repayment at the counter, and the *Convert* shortcut shown on a unit shortage (calls Inventory's `StockConverter`, permission `inventory.convert`).
- **Tables (3):** `pos_shifts`, `pos_cash_movements`, `pos_held_bills`.
- **Offers:** `ShiftService` (`currentShift(adminId)`) used by Payment for linking cash.
- **Events:** `ShiftOpened`, `ShiftClosed`.
- **Depends on:** Product, Customer, Sales, Inventory (`StockConverter`, `StockQuery`), Payment (read shift totals), Credit (`DebtCollection`).

---

## Ownership check

| Module | Tables | Module | Tables |
|---|---|---|---|
| Shared | 3 | Pricing | 2 |
| Setting | 2 | Promotion | 5 |
| Auth | 3 | Inventory | 14 |
| Admin | 1 | Order | 6 |
| Role | 4 | Payment | 5 |
| Notification | 3 | Credit | 4 |
| Report | 2 | Sales | 0 |
| Category | 1 | Cart | 2 |
| Brand | 1 | POS | 3 |
| Product | 11 | Supplier | 3 |
| Customer | 5 | Slider | 2 |
| | | **Total** | **82** |

Every table has exactly one owning module, and only that module writes to it.

## Who may write the shared figures

| Figure | Only writer | How others cause a change |
|---|---|---|
| `orders.status`, snapshots, totals | Order | Sales calls `OrderWriter` / `OrderLifecycle` |
| `orders.paid_amount`, `refunded_amount`, `payment_status` | Order | Payment and Credit call `OrderPaymentPort` |
| `orders.debt_status`, `credit_amount` | Order | Credit calls `OrderDebtPort` |
| `orders.inventory_status`, `cost_total` | Order | Sales passes Inventory's result to `OrderWriter::recordIssue` |
| Unit balances, stock totals and their cost | Inventory | Sales calls `StockAllocator`; admin and POS call `StockConverter` |
| Credit balance and receivables | Credit | Sales calls `CreditLedger` |
| Promotion counters | Promotion | Sales calls `PromotionUsageRecorder` |
