# Data Dictionary

Generated from the Phase 2 schema specification. It lists every table and column of the business schema. Conventions (naming, types, time, money, deletion) are explained in [database-design.md](database-design.md); keys and indexes are listed in [database-indexes.md](database-indexes.md); relationships are drawn in [database-erd.md](database-erd.md).

**Reading the tables**

- *Null*: `YES` = the column may be NULL.
- *Default*: database default; empty = none (the application must supply a value).
- `GENERATED` columns are stored generated columns computed by MySQL; the expression is in the description.
- Columns named `*_type` + `*_id` without a foreign key are polymorphic references, documented in the description.

## Table catalogue

### 1. Authentication and RBAC — 8 tables

| Table | Owner module | Deletion | Purpose |
|---|---|---|---|
| [`admins`](#admins) | Admin | Soft delete (`deleted_at`) | Back-office user accounts: super admin, managers, cashiers, warehouse and accounting staff. |
| [`roles`](#roles) | Role | Hard delete allowed | Named sets of permissions. System roles cannot be deleted. |
| [`permissions`](#permissions) | Role | Hard delete allowed | Catalogue of granular abilities, seeded from code (module.action). |
| [`role_permissions`](#role_permissions) | Role | Hard delete allowed | Pivot: permissions granted to a role. |
| [`admin_roles`](#admin_roles) | Role | Hard delete allowed | Pivot: roles assigned to a back-office user. |
| [`admin_password_reset_tokens`](#admin_password_reset_tokens) | Auth | Hard delete allowed | Laravel password broker table for the admin guard. |
| [`customer_password_reset_tokens`](#customer_password_reset_tokens) | Auth | Hard delete allowed | Laravel password broker table for the customer guard. |
| [`auth_login_logs`](#auth_login_logs) | Auth | Append-only (no update, no delete) | Login attempts for both guards; supports throttling review and security audit. |

### 2. Customer and Pricing — 7 tables

| Table | Owner module | Deletion | Purpose |
|---|---|---|---|
| [`customer_groups`](#customer_groups) | Customer | Hard delete allowed | Customer groups (RETAIL, WHOLESALE, ...). Each has a default price list. |
| [`customers`](#customers) | Customer | Soft delete (`deleted_at`) | Customer accounts for both channels, including the single system walk-in customer. |
| [`customer_addresses`](#customer_addresses) | Customer | Hard delete allowed | Delivery address book. Orders copy the address, so rows can be edited or removed freely. |
| [`customer_group_requests`](#customer_group_requests) | Customer | Hard delete allowed | Requests from customers to join another group (wholesale request). Decided by an admin. |
| [`customer_group_histories`](#customer_group_histories) | Customer | Append-only (no update, no delete) | Every change of a customer's group, with actor and reason. |
| [`price_lists`](#price_lists) | Pricing | Soft delete (`deleted_at`) | Configurable price lists. Exactly one is the base (retail) list. |
| [`price_list_items`](#price_list_items) | Pricing | Append-only (no update, no delete) | Versioned selling prices per price list, selling unit and quantity tier. Rows are never updated except to set ends_at; a change inserts a new row. This table is the selling-price history. |

### 3. Product Catalog — 13 tables

| Table | Owner module | Deletion | Purpose |
|---|---|---|---|
| [`categories`](#categories) | Category | Soft delete (`deleted_at`) | Product category tree. |
| [`brands`](#brands) | Brand | Soft delete (`deleted_at`) | Product brands. |
| [`units`](#units) | Product | Hard delete allowed | Master list of units of measure and packaging (can, bottle, pack, carton, case, box, bag, piece...). A different pack size is a different unit, e.g. "Thùng 24" and "Thùng 20". |
| [`products`](#products) | Product | Soft delete (`deleted_at`) | Product master: descriptive data and rules shared by all variants. |
| [`product_images`](#product_images) | Product | Hard delete allowed | Product and variant images. |
| [`attributes`](#attributes) | Product | Soft delete (`deleted_at`) | Admin-defined dynamic attributes (flavour, size, colour, origin...). |
| [`attribute_values`](#attribute_values) | Product | Hard delete allowed | Predefined values of an attribute. |
| [`product_attributes`](#product_attributes) | Product | Hard delete allowed | Attributes used by a product and their role for that product. |
| [`product_attribute_values`](#product_attribute_values) | Product | Hard delete allowed | Descriptive (non-variant) attribute values of a product. |
| [`product_variants`](#product_variants) | Product | Soft delete (`deleted_at`) | The stock-keeping unit: what is stocked, costed and sold. Every product has at least one. |
| [`product_variant_attribute_values`](#product_variant_attribute_values) | Product | Hard delete allowed | The attribute values that define a variant (one value per variant-defining attribute). |
| [`product_variant_units`](#product_variant_units) | Product | Hard delete allowed | The packaging/selling units of a variant. Each is stocked, priced, scanned, purchased and sold in its own right. Exactly one unit per variant is the reconciliation basis (factor 1); every other unit has a positive integer factor relative to it. A unit can be deleted only while unused; afterwards foreign keys block deletion and it is deactivated instead. |
| [`product_barcodes`](#product_barcodes) | Product | Hard delete allowed | Barcodes. Each identifies one selling unit of one variant. |

### 4. Inventory and Purchasing — 17 tables

| Table | Owner module | Deletion | Purpose |
|---|---|---|---|
| [`warehouses`](#warehouses) | Inventory | Hard delete allowed | Stock locations. Exactly one row (the default warehouse) in this release. |
| [`suppliers`](#suppliers) | Supplier | Soft delete (`deleted_at`) | Suppliers. |
| [`purchase_orders`](#purchase_orders) | Supplier | Never deleted (state changes only) | Orders placed with suppliers. |
| [`purchase_order_items`](#purchase_order_items) | Supplier | Never deleted (state changes only) | Lines of a purchase order. |
| [`goods_receipts`](#goods_receipts) | Inventory | Never deleted (state changes only) | Goods received into stock (purchases and opening balances). Posting creates batches; a posted receipt is immutable. |
| [`goods_receipt_items`](#goods_receipt_items) | Inventory | Never deleted (state changes only) | Lines of a goods receipt, each in the unit actually received. One delivery of the same lot may have several lines in different units (1 carton and 24 cans); each line feeds its own unit balance of the batch. |
| [`inventory_batches`](#inventory_batches) | Inventory | Never deleted (state changes only) | Stock lots of a variant: lot code and expiry date, the unit of traceability and FEFO. A batch holds no quantity itself; its stock is in inventory_batch_balances, one row per unit. |
| [`inventory_batch_balances`](#inventory_batch_balances) | Inventory | Never deleted (state changes only) | Stock of one unit inside one batch: the unit-specific balance. Quantities and cost are a projection of inventory_transactions. Rows are created on first receipt or conversion into that unit and are kept at zero afterwards. |
| [`inventory_stocks`](#inventory_stocks) | Inventory | Never deleted (state changes only) | Stock totals per variant and unit (sum of that unit's batch balances). Read by the catalogue and POS for per-unit stock state; its rows are the lock anchors that serialise stock operations. |
| [`inventory_transactions`](#inventory_transactions) | Inventory | Append-only (no update, no delete) | The stock ledger: one row for every change of a unit balance, in the unit it happened in. Never updated or deleted. |
| [`inventory_reservations`](#inventory_reservations) | Inventory | Never deleted (state changes only) | Stock held on a specific unit balance for a placed online order line until it is issued or cancelled. Always in the unit of the order line. |
| [`order_item_allocations`](#order_item_allocations) | Inventory | Never deleted (state changes only) | Stock actually issued for an order line, per batch, in the unit of the line, with the cost taken from that batch's unit balance. This is the cost-of-goods-sold record. |
| [`stock_adjustments`](#stock_adjustments) | Inventory | Never deleted (state changes only) | Stock corrections: stock-take differences, damage, expiry write-off. Not used for repacking between units (see stock_conversions). |
| [`stock_adjustment_items`](#stock_adjustment_items) | Inventory | Never deleted (state changes only) | Lines of a stock adjustment, each for one unit balance of a batch. |
| [`stock_conversions`](#stock_conversions) | Inventory | Append-only (no update, no delete) | Stock conversion documents: explicit repacking of stock from one unit into another unit of the same variant (break a carton into cans, or combine cans into a carton). Posted atomically when created; never edited or deleted. A mistake is corrected by a reversing document. |
| [`stock_conversion_items`](#stock_conversion_items) | Inventory | Append-only (no update, no delete) | Lines of a stock conversion. Each line converts whole units of one unit into whole units of another unit inside one batch, moving the matching cost. |
| [`product_cost_histories`](#product_cost_histories) | Inventory | Append-only (no update, no delete) | Purchase cost history per variant unit: one row whenever a receipt brings in stock of a unit at a cost different from the previous one. |

### 5. Sales and Orders — 11 tables

| Table | Owner module | Deletion | Purpose |
|---|---|---|---|
| [`carts`](#carts) | Cart | Hard delete allowed | Online shopping carts for guests (by token) and customers. Holds no prices and no stock. |
| [`cart_items`](#cart_items) | Cart | Hard delete allowed | Lines of a cart: selling unit and quantity only. |
| [`pos_shifts`](#pos_shifts) | POS | Never deleted (state changes only) | Cashier shifts with opening float and cash count at closing. |
| [`pos_cash_movements`](#pos_cash_movements) | POS | Append-only (no update, no delete) | Cash put into or taken out of the drawer during a shift, other than sales. |
| [`pos_held_bills`](#pos_held_bills) | POS | Hard delete allowed | Parked POS bills. Drafts only: no prices are trusted and no stock is held. |
| [`orders`](#orders) | Order | Never deleted (state changes only) | Sales orders from both channels with commercial snapshots and four independent status dimensions. Never deleted. |
| [`order_items`](#order_items) | Order | Never deleted (state changes only) | Order lines with full product, price and cost snapshots. Immutable after placement except return and cost fields. |
| [`order_discounts`](#order_discounts) | Order | Append-only (no update, no delete) | Every discount applied to an order or a line, with its source. |
| [`order_status_histories`](#order_status_histories) | Order | Append-only (no update, no delete) | Timeline of order status changes. |
| [`order_returns`](#order_returns) | Order | Never deleted (state changes only) | Return documents against completed orders. |
| [`order_return_items`](#order_return_items) | Order | Never deleted (state changes only) | Lines of a return. |

### 6. Payments and Credit — 9 tables

| Table | Owner module | Deletion | Purpose |
|---|---|---|---|
| [`payment_methods`](#payment_methods) | Payment | Hard delete allowed | Payment methods and where they are offered. |
| [`payments`](#payments) | Payment | Append-only (no update, no delete) | Every movement of real money: order payments, debt repayments and refunds. One row per attempt. A succeeded row is never changed or deleted. |
| [`payment_gateway_transactions`](#payment_gateway_transactions) | Payment | Never deleted (state changes only) | Requests sent to MoMo/ZaloPay for a payment and their results. |
| [`payment_gateway_callbacks`](#payment_gateway_callbacks) | Payment | Append-only (no update, no delete) | Raw log of gateway callbacks (IPN). Guarantees each callback is processed once. |
| [`refunds`](#refunds) | Payment | Never deleted (state changes only) | Refund obligations: money owed back to a customer after a cancellation, return or overpayment. Fulfilled by OUT payments. |
| [`customer_credit_accounts`](#customer_credit_accounts) | Credit | Never deleted (state changes only) | One debt account per credit customer. balance is a projection of credit_transactions. |
| [`credit_transactions`](#credit_transactions) | Credit | Append-only (no update, no delete) | The customer debt ledger. Append-only; mistakes are corrected by a REVERSAL row. |
| [`customer_debts`](#customer_debts) | Credit | Never deleted (state changes only) | Open items (receivables): one per order sold on credit, plus opening balances and manual increases. Repayments are allocated to these rows. |
| [`credit_allocations`](#credit_allocations) | Credit | Append-only (no update, no delete) | How a debt-reducing ledger row (repayment, return credit, write-off, adjustment) was applied to individual receivables. |

### 7. Marketing and System — 17 tables

| Table | Owner module | Deletion | Purpose |
|---|---|---|---|
| [`promotions`](#promotions) | Promotion | Soft delete (`deleted_at`) | Promotion rules: coupon promotions, scheduled sale campaigns and free-shipping rules. |
| [`coupons`](#coupons) | Promotion | Hard delete allowed | Coupon codes belonging to a coupon promotion. |
| [`promotion_targets`](#promotion_targets) | Promotion | Hard delete allowed | Products, variants, categories or brands a promotion applies to or excludes. |
| [`promotion_customer_groups`](#promotion_customer_groups) | Promotion | Hard delete allowed | Customer groups eligible for a promotion. |
| [`promotion_usages`](#promotion_usages) | Promotion | Never deleted (state changes only) | Use of a promotion by an order. Enforces usage limits and is reverted when the order is cancelled. |
| [`sliders`](#sliders) | Slider | Soft delete (`deleted_at`) | Homepage hero slides. |
| [`banners`](#banners) | Slider | Soft delete (`deleted_at`) | Promotional banners in fixed storefront positions. |
| [`pages`](#pages) | Setting | Soft delete (`deleted_at`) | Static content pages (about, policies, contact). |
| [`notifications`](#notifications) | Notification | Hard delete allowed | In-app notifications (Laravel database notification channel) for admins and customers. |
| [`notification_templates`](#notification_templates) | Notification | Hard delete allowed | Editable message templates per event and channel. |
| [`notification_logs`](#notification_logs) | Notification | Never deleted (state changes only) | Delivery log of outbound notifications (email, Zalo) with retry state. |
| [`settings`](#settings) | Setting | Hard delete allowed | Typed key-value configuration. |
| [`audit_logs`](#audit_logs) | Shared | Append-only (no update, no delete) | Record of important administrative changes. |
| [`idempotency_keys`](#idempotency_keys) | Shared | Hard delete allowed | Results of idempotent write requests (place order, POS checkout, record payment). Purged after expiry. |
| [`document_sequences`](#document_sequences) | Shared | Hard delete allowed | Counters for human-readable document codes, per document type and period. |
| [`daily_sales_summaries`](#daily_sales_summaries) | Report | Hard delete allowed | Rebuildable projection for dashboards and period reports. Never a source of truth. |
| [`daily_product_sales_summaries`](#daily_product_sales_summaries) | Report | Hard delete allowed | Rebuildable projection of sales per selling unit and day. |

**Total: 82 business tables**, plus 6 Laravel infrastructure tables (`sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`) described in database-design.md.

---

## 1. Authentication and RBAC

### admins

Back-office user accounts: super admin, managers, cashiers, warehouse and accounting staff.

- **Owner module:** Admin
- **Deletion:** Soft delete (`deleted_at`)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `name` | VARCHAR(150) | NO |  | Full name. |
| `email` | VARCHAR(191) | NO |  | Login identifier. Unique. |
| `phone` | VARCHAR(20) | YES |  | Alternative login identifier. Unique. |
| `password` | VARCHAR(255) | NO |  | Password hash. |
| `is_super_admin` | TINYINT(1) | NO | `0` | 1 = bypasses all permission checks; cannot be disabled, deleted or demoted by other users. |
| `status` | VARCHAR(20) | NO | `ACTIVE` | ACTIVE, DISABLED. |
| `last_login_at` | DATETIME | YES |  | Last successful login. |
| `last_login_ip` | VARCHAR(45) | YES |  | IP of the last successful login. |
| `password_changed_at` | DATETIME | YES |  | Used to invalidate older sessions. |
| `remember_token` | VARCHAR(100) | YES |  | Laravel remember-me token. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |
| `deleted_at` | DATETIME | YES |  | Soft-delete marker. |

### roles

Named sets of permissions. System roles cannot be deleted.

- **Owner module:** Role
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(50) | NO |  | Stable code, e.g. MANAGER, CASHIER. Unique. |
| `name` | VARCHAR(100) | NO |  | Display name. |
| `description` | VARCHAR(255) | YES |  |  |
| `is_system` | TINYINT(1) | NO | `0` | 1 = seeded role, cannot be deleted. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### permissions

Catalogue of granular abilities, seeded from code (module.action).

- **Owner module:** Role
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(100) | NO |  | e.g. order.cancel, inventory.adjust, credit.write_off. Unique. |
| `module` | VARCHAR(50) | NO |  | Owning module, used to group the permission matrix. |
| `name` | VARCHAR(150) | NO |  | Display name. |
| `description` | VARCHAR(255) | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### role_permissions

Pivot: permissions granted to a role.

- **Owner module:** Role
- **Deletion:** Hard delete allowed
- **Primary key:** `role_id`, `permission_id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `role_id` | BIGINT UNSIGNED | NO |  | FK → `roles.id`. |
| `permission_id` | BIGINT UNSIGNED | NO |  | FK → `permissions.id`. |
| `created_at` | DATETIME | NO |  | Row creation time. |

### admin_roles

Pivot: roles assigned to a back-office user.

- **Owner module:** Role
- **Deletion:** Hard delete allowed
- **Primary key:** `admin_id`, `role_id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `admin_id` | BIGINT UNSIGNED | NO |  | FK → `admins.id`. |
| `role_id` | BIGINT UNSIGNED | NO |  | FK → `roles.id`. |
| `created_at` | DATETIME | NO |  | Row creation time. |

### admin_password_reset_tokens

Laravel password broker table for the admin guard.

- **Owner module:** Auth
- **Deletion:** Hard delete allowed
- **Primary key:** `email`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `email` | VARCHAR(191) | NO |  | Account email (primary key). |
| `token` | VARCHAR(255) | NO |  | Hashed reset token. |
| `created_at` | DATETIME | YES |  | Used for expiry. |

### customer_password_reset_tokens

Laravel password broker table for the customer guard.

- **Owner module:** Auth
- **Deletion:** Hard delete allowed
- **Primary key:** `email`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `email` | VARCHAR(191) | NO |  | Account email (primary key). |
| `token` | VARCHAR(255) | NO |  | Hashed reset token. |
| `created_at` | DATETIME | YES |  | Used for expiry. |

### auth_login_logs

Login attempts for both guards; supports throttling review and security audit.

- **Owner module:** Auth
- **Deletion:** Append-only (no update, no delete)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `guard` | VARCHAR(20) | NO |  | CUSTOMER, ADMIN. |
| `user_id` | BIGINT UNSIGNED | YES |  | Resolved account id (no FK: polymorphic by guard). |
| `identifier` | VARCHAR(191) | NO |  | Phone or email typed by the user. |
| `succeeded` | TINYINT(1) | NO |  | 1 = successful login. |
| `failure_reason` | VARCHAR(50) | YES |  | INVALID_CREDENTIALS, LOCKED, THROTTLED... |
| `ip_address` | VARCHAR(45) | YES |  |  |
| `user_agent` | VARCHAR(500) | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |

---

## 2. Customer and Pricing

### customer_groups

Customer groups (RETAIL, WHOLESALE, ...). Each has a default price list.

- **Owner module:** Customer
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(30) | NO |  | RETAIL, WHOLESALE. Unique. |
| `name` | VARCHAR(100) | NO |  | Display name. |
| `description` | VARCHAR(255) | YES |  |  |
| `default_price_list_id` | BIGINT UNSIGNED | NO |  | Price list used by members without a personal list. FK → `price_lists.id`. |
| `is_registration_default` | TINYINT(1) | NO | `0` | 1 = group given to newly registered customers. |
| `registration_default_key` | TINYINT GENERATED | YES |  | Stored generated column: IF(is_registration_default = 1, 1, NULL). Unique, so only one group can be the registration default. Unique. |
| `is_system` | TINYINT(1) | NO | `0` | 1 = seeded group, cannot be deleted. |
| `is_active` | TINYINT(1) | NO | `1` |  |
| `sort_order` | INT | NO | `0` |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### customers

Customer accounts for both channels, including the single system walk-in customer.

- **Owner module:** Customer
- **Deletion:** Soft delete (`deleted_at`)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(20) | NO |  | Human-readable code, e.g. KH000123. Unique. |
| `customer_group_id` | BIGINT UNSIGNED | NO |  | Current group. FK → `customer_groups.id`. |
| `price_list_id` | BIGINT UNSIGNED | YES |  | Optional personal price list that overrides the group default. FK → `price_lists.id`. |
| `name` | VARCHAR(150) | NO |  | Full name. |
| `search_name` | VARCHAR(150) | NO |  | Lower-case, accent-folded name for searching. |
| `phone` | VARCHAR(20) | YES |  | Primary identifier. NULL only for the walk-in customer. Unique. |
| `email` | VARCHAR(191) | YES |  | Optional; required for password reset. Unique. |
| `password` | VARCHAR(255) | YES |  | Password hash. NULL for customers created at POS or by staff who have no web login yet. |
| `is_walk_in` | TINYINT(1) | NO | `0` | 1 = the system walk-in customer. |
| `walk_in_key` | TINYINT GENERATED | YES |  | Stored generated column: IF(is_walk_in = 1, 1, NULL). Unique, so there is exactly one walk-in row. Unique. |
| `credit_enabled` | TINYINT(1) | NO | `0` | 1 = may buy on credit (set by an admin). |
| `status` | VARCHAR(20) | NO | `ACTIVE` | ACTIVE, LOCKED. |
| `business_name` | VARCHAR(200) | YES |  | For wholesale customers. |
| `tax_code` | VARCHAR(20) | YES |  |  |
| `note` | TEXT | YES |  | Internal note. |
| `email_verified_at` | DATETIME | YES |  |  |
| `last_login_at` | DATETIME | YES |  |  |
| `remember_token` | VARCHAR(100) | YES |  | Laravel remember-me token. |
| `created_by_admin_id` | BIGINT UNSIGNED | YES |  | Staff who created the record; NULL for self-registration. FK → `admins.id`. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |
| `deleted_at` | DATETIME | YES |  | Soft-delete marker. |

### customer_addresses

Delivery address book. Orders copy the address, so rows can be edited or removed freely.

- **Owner module:** Customer
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `customer_id` | BIGINT UNSIGNED | NO |  | FK → `customers.id`. |
| `label` | VARCHAR(50) | YES |  | e.g. Home, Shop. |
| `receiver_name` | VARCHAR(150) | NO |  |  |
| `receiver_phone` | VARCHAR(20) | NO |  |  |
| `province_code` | VARCHAR(10) | YES |  | Administrative code, when chosen from a list. |
| `province_name` | VARCHAR(100) | NO |  | Province/city name. |
| `ward_code` | VARCHAR(10) | YES |  | Administrative code, when chosen from a list. |
| `ward_name` | VARCHAR(100) | NO |  | Ward/commune (two-level administrative structure). |
| `address_line` | VARCHAR(255) | NO |  | House number, street. |
| `note` | VARCHAR(255) | YES |  | Delivery hint. |
| `is_default` | TINYINT(1) | NO | `0` | One default per customer (enforced by the service). |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### customer_group_requests

Requests from customers to join another group (wholesale request). Decided by an admin.

- **Owner module:** Customer
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `customer_id` | BIGINT UNSIGNED | NO |  | FK → `customers.id`. |
| `current_group_id` | BIGINT UNSIGNED | NO |  | Group at the time of the request. FK → `customer_groups.id`. |
| `requested_group_id` | BIGINT UNSIGNED | NO |  | FK → `customer_groups.id`. |
| `status` | VARCHAR(20) | NO | `PENDING` | PENDING, APPROVED, REJECTED, CANCELLED. |
| `pending_key` | BIGINT UNSIGNED GENERATED | YES |  | Stored generated column: IF(status = 'PENDING', customer_id, NULL). Unique, so a customer has at most one open request. Unique. |
| `business_name` | VARCHAR(200) | YES |  |  |
| `tax_code` | VARCHAR(20) | YES |  |  |
| `business_address` | VARCHAR(255) | YES |  |  |
| `note` | TEXT | YES |  | Customer's message. |
| `reviewed_by_admin_id` | BIGINT UNSIGNED | YES |  | FK → `admins.id`. |
| `reviewed_at` | DATETIME | YES |  |  |
| `review_note` | VARCHAR(500) | YES |  | Reason given to the customer. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### customer_group_histories

Every change of a customer's group, with actor and reason.

- **Owner module:** Customer
- **Deletion:** Append-only (no update, no delete)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `customer_id` | BIGINT UNSIGNED | NO |  | FK → `customers.id`. |
| `from_group_id` | BIGINT UNSIGNED | YES |  | NULL for the initial assignment. FK → `customer_groups.id`. |
| `to_group_id` | BIGINT UNSIGNED | NO |  | FK → `customer_groups.id`. |
| `customer_group_request_id` | BIGINT UNSIGNED | YES |  | Request that led to the change, if any. FK → `customer_group_requests.id`. |
| `changed_by_admin_id` | BIGINT UNSIGNED | YES |  | NULL = system (registration). FK → `admins.id`. |
| `reason` | VARCHAR(500) | YES |  | Why the group was changed. |
| `created_at` | DATETIME | NO |  | Row creation time. |

### price_lists

Configurable price lists. Exactly one is the base (retail) list.

- **Owner module:** Pricing
- **Deletion:** Soft delete (`deleted_at`)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(30) | NO |  | e.g. RETAIL, WHOLESALE, WS_VIP. Unique. |
| `name` | VARCHAR(100) | NO |  |  |
| `description` | VARCHAR(255) | YES |  |  |
| `is_base` | TINYINT(1) | NO | `0` | 1 = base list: fallback for missing prices and source of the reference price. |
| `base_key` | TINYINT GENERATED | YES |  | Stored generated column: IF(is_base = 1, 1, NULL). Unique, so there is exactly one base list. Unique. |
| `currency` | CHAR(3) | NO | `VND` | ISO currency code. |
| `starts_at` | DATETIME | YES |  | List is valid from (NULL = always). |
| `ends_at` | DATETIME | YES |  | List is valid until (NULL = open-ended). |
| `is_active` | TINYINT(1) | NO | `1` |  |
| `created_by_admin_id` | BIGINT UNSIGNED | YES |  | FK → `admins.id`. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |
| `deleted_at` | DATETIME | YES |  | Soft-delete marker. |

### price_list_items

Versioned selling prices per price list, selling unit and quantity tier. Rows are never updated except to set ends_at; a change inserts a new row. This table is the selling-price history.

- **Owner module:** Pricing
- **Deletion:** Append-only (no update, no delete)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `price_list_id` | BIGINT UNSIGNED | NO |  | FK → `price_lists.id`. |
| `product_variant_unit_id` | BIGINT UNSIGNED | NO |  | The priced selling unit of a variant. FK → `product_variant_units.id`. |
| `min_quantity` | INT UNSIGNED | NO | `1` | Tier threshold: the price applies from this quantity of the selling unit up to the next tier. |
| `price` | DECIMAL(15,2) | NO |  | Unit price, tax-inclusive. |
| `starts_at` | DATETIME | NO |  | Effective from. |
| `ends_at` | DATETIME | YES |  | Effective until (exclusive). NULL = current. |
| `created_by_admin_id` | BIGINT UNSIGNED | YES |  | FK → `admins.id`. |
| `closed_by_admin_id` | BIGINT UNSIGNED | YES |  | Who superseded this row. FK → `admins.id`. |
| `change_reason` | VARCHAR(255) | YES |  | Why the price was changed. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

---

## 3. Product Catalog

### categories

Product category tree.

- **Owner module:** Category
- **Deletion:** Soft delete (`deleted_at`)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `parent_id` | BIGINT UNSIGNED | YES |  | Parent category; NULL = root. FK → `categories.id`. |
| `name` | VARCHAR(150) | NO |  |  |
| `slug` | VARCHAR(191) | NO |  | URL key. Unique. |
| `description` | TEXT | YES |  |  |
| `image_path` | VARCHAR(255) | YES |  | Tile image for the storefront. |
| `depth` | TINYINT UNSIGNED | NO | `0` | 0 = root. |
| `path` | VARCHAR(255) | NO | `/` | Materialised path of ancestor ids, e.g. /3/17/. Lets a category page include all descendants with one prefix query. |
| `sort_order` | INT | NO | `0` |  |
| `is_active` | TINYINT(1) | NO | `1` |  |
| `is_featured` | TINYINT(1) | NO | `0` | 1 = shown as a product tab on the homepage. |
| `featured_sort_order` | INT | NO | `0` | Order on the homepage. |
| `meta_title` | VARCHAR(255) | YES |  |  |
| `meta_description` | VARCHAR(500) | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |
| `deleted_at` | DATETIME | YES |  | Soft-delete marker. |

### brands

Product brands.

- **Owner module:** Brand
- **Deletion:** Soft delete (`deleted_at`)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `name` | VARCHAR(150) | NO |  |  |
| `slug` | VARCHAR(191) | NO |  | Unique. |
| `logo_path` | VARCHAR(255) | YES |  |  |
| `description` | TEXT | YES |  |  |
| `is_active` | TINYINT(1) | NO | `1` |  |
| `sort_order` | INT | NO | `0` |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |
| `deleted_at` | DATETIME | YES |  | Soft-delete marker. |

### units

Master list of units of measure and packaging (can, bottle, pack, carton, case, box, bag, piece...). A different pack size is a different unit, e.g. "Thùng 24" and "Thùng 20".

- **Owner module:** Product
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(20) | NO |  | Stable code, e.g. CAN, CARTON24. Unique. |
| `name` | VARCHAR(50) | NO |  | Vietnamese display name, e.g. lon, thùng 24 lon. |
| `symbol` | VARCHAR(20) | NO |  | Short label for receipts and tables, e.g. lon, th. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### products

Product master: descriptive data and rules shared by all variants.

- **Owner module:** Product
- **Deletion:** Soft delete (`deleted_at`)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `category_id` | BIGINT UNSIGNED | NO |  | Primary category. FK → `categories.id`. |
| `brand_id` | BIGINT UNSIGNED | YES |  | FK → `brands.id`. |
| `name` | VARCHAR(255) | NO |  |  |
| `slug` | VARCHAR(191) | NO |  | Unique. |
| `search_name` | VARCHAR(255) | NO |  | Lower-case, accent-folded name for searching. |
| `short_description` | VARCHAR(1000) | YES |  | Summary shown next to the price. |
| `description` | LONGTEXT | YES |  | Rich text (sanitised). |
| `product_type` | VARCHAR(20) | NO | `SIMPLE` | SIMPLE (one default variant) or VARIABLE (variants by attributes). |
| `track_expiry` | TINYINT(1) | NO | `1` | 1 = expiry date is mandatory on every batch. |
| `min_shelf_life_days` | SMALLINT UNSIGNED | NO | `0` | Batches with fewer remaining days are not sellable. |
| `near_expiry_warning_days` | SMALLINT UNSIGNED | YES |  | Alert threshold; NULL = use the system setting. |
| `is_returnable` | TINYINT(1) | NO | `1` | 0 = cannot be returned (fresh/chilled goods). |
| `status` | VARCHAR(20) | NO | `DRAFT` | DRAFT, ACTIVE, INACTIVE. |
| `is_featured` | TINYINT(1) | NO | `0` |  |
| `published_at` | DATETIME | YES |  |  |
| `meta_title` | VARCHAR(255) | YES |  |  |
| `meta_description` | VARCHAR(500) | YES |  |  |
| `created_by_admin_id` | BIGINT UNSIGNED | YES |  | FK → `admins.id`. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |
| `deleted_at` | DATETIME | YES |  | Soft-delete marker. |

### product_images

Product and variant images.

- **Owner module:** Product
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `product_id` | BIGINT UNSIGNED | NO |  | FK → `products.id`. |
| `product_variant_id` | BIGINT UNSIGNED | YES |  | Set when the image belongs to one variant. FK → `product_variants.id`. |
| `path` | VARCHAR(255) | NO |  | Storage path. |
| `alt_text` | VARCHAR(255) | YES |  | Alternative text for accessibility. |
| `sort_order` | INT | NO | `0` |  |
| `is_primary` | TINYINT(1) | NO | `0` |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### attributes

Admin-defined dynamic attributes (flavour, size, colour, origin...).

- **Owner module:** Product
- **Deletion:** Soft delete (`deleted_at`)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(50) | NO |  | Unique. |
| `name` | VARCHAR(100) | NO |  |  |
| `input_type` | VARCHAR(20) | NO | `SELECT` | SELECT (predefined values), TEXT, NUMBER. |
| `is_variant_defining` | TINYINT(1) | NO | `0` | Default role: 1 = can generate variants. |
| `is_filterable` | TINYINT(1) | NO | `0` | 1 = offered as a storefront filter. |
| `is_visible` | TINYINT(1) | NO | `1` | 1 = shown on the product page. |
| `sort_order` | INT | NO | `0` |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |
| `deleted_at` | DATETIME | YES |  | Soft-delete marker. |

### attribute_values

Predefined values of an attribute.

- **Owner module:** Product
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `attribute_id` | BIGINT UNSIGNED | NO |  | FK → `attributes.id`. |
| `value` | VARCHAR(150) | NO |  | Display value, e.g. Dâu, 330 ml. |
| `slug` | VARCHAR(150) | NO |  | URL/filter key. |
| `color_hex` | CHAR(7) | YES |  | Swatch colour for colour attributes. |
| `sort_order` | INT | NO | `0` |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### product_attributes

Attributes used by a product and their role for that product.

- **Owner module:** Product
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `product_id` | BIGINT UNSIGNED | NO |  | FK → `products.id`. |
| `attribute_id` | BIGINT UNSIGNED | NO |  | FK → `attributes.id`. |
| `is_variant_defining` | TINYINT(1) | NO | `0` | 1 = this attribute distinguishes the product's variants. |
| `sort_order` | INT | NO | `0` |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### product_attribute_values

Descriptive (non-variant) attribute values of a product.

- **Owner module:** Product
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `product_id` | BIGINT UNSIGNED | NO |  | FK → `products.id`. |
| `attribute_id` | BIGINT UNSIGNED | NO |  | FK → `attributes.id`. |
| `attribute_value_id` | BIGINT UNSIGNED | YES |  | Chosen predefined value. FK → `attribute_values.id`. |
| `text_value` | VARCHAR(500) | YES |  | Free value for TEXT/NUMBER attributes. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### product_variants

The stock-keeping unit: what is stocked, costed and sold. Every product has at least one.

- **Owner module:** Product
- **Deletion:** Soft delete (`deleted_at`)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `product_id` | BIGINT UNSIGNED | NO |  | FK → `products.id`. |
| `sku` | VARCHAR(64) | NO |  | Unique; never reused. Unique. |
| `name` | VARCHAR(255) | YES |  | Variant label, e.g. Dâu / 330 ml. NULL for the default variant. |
| `option_signature` | VARCHAR(255) | NO |  | Canonical string of the variant's attribute values (sorted attribute_id:value_id pairs); empty for the default variant. |
| `is_default` | TINYINT(1) | NO | `0` | 1 = default variant of the product. |
| `status` | VARCHAR(20) | NO | `ACTIVE` | ACTIVE, INACTIVE. |
| `low_stock_threshold` | INT UNSIGNED | YES |  | Low-stock alert threshold expressed in the reconciliation basis (sum of quantity x factor over all units); NULL = use the system setting. |
| `weight_grams` | INT UNSIGNED | YES |  | Shipping weight. |
| `sort_order` | INT | NO | `0` |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |
| `deleted_at` | DATETIME | YES |  | Soft-delete marker. |

### product_variant_attribute_values

The attribute values that define a variant (one value per variant-defining attribute).

- **Owner module:** Product
- **Deletion:** Hard delete allowed
- **Primary key:** `product_variant_id`, `attribute_id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `product_variant_id` | BIGINT UNSIGNED | NO |  | FK → `product_variants.id`. |
| `attribute_id` | BIGINT UNSIGNED | NO |  | FK → `attributes.id`. |
| `attribute_value_id` | BIGINT UNSIGNED | NO |  | FK → `attribute_values.id`. |

### product_variant_units

The packaging/selling units of a variant. Each is stocked, priced, scanned, purchased and sold in its own right. Exactly one unit per variant is the reconciliation basis (factor 1); every other unit has a positive integer factor relative to it. A unit can be deleted only while unused; afterwards foreign keys block deletion and it is deactivated instead.

- **Owner module:** Product
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `product_variant_id` | BIGINT UNSIGNED | NO |  | FK → `product_variants.id`. |
| `unit_id` | BIGINT UNSIGNED | NO |  | FK → `units.id`. |
| `conversion_factor` | INT UNSIGNED | NO | `1` | How many basis units one of this unit contains (carton = 24, can = 1). Positive integer. Cannot be changed once the unit has any stock transaction. |
| `is_basis` | TINYINT(1) | NO | `0` | 1 = the variant's reconciliation basis. Used only to reconcile quantities across units; it does not have to be sold or purchased. |
| `basis_key` | BIGINT UNSIGNED GENERATED | YES |  | Stored generated column: IF(is_basis = 1, product_variant_id, NULL). Unique, so each variant has exactly one reconciliation basis. Unique. |
| `sku` | VARCHAR(64) | YES |  | Optional SKU of this packaging; when empty the variant SKU is used. Unique. |
| `default_purchase_cost` | DECIMAL(15,4) | YES |  | Reference purchase price per this unit; pre-fills purchase and receipt lines. |
| `min_sale_price` | DECIMAL(15,2) | YES |  | Optional floor price per this unit; selling below needs a permission. |
| `is_sellable_online` | TINYINT(1) | NO | `1` |  |
| `is_sellable_pos` | TINYINT(1) | NO | `1` |  |
| `is_purchasable` | TINYINT(1) | NO | `1` | Can be used on purchase orders and receipts. |
| `is_active` | TINYINT(1) | NO | `1` | 0 = no longer used for new transactions; history is kept. |
| `sort_order` | INT | NO | `0` |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### product_barcodes

Barcodes. Each identifies one selling unit of one variant.

- **Owner module:** Product
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `product_variant_unit_id` | BIGINT UNSIGNED | NO |  | FK → `product_variant_units.id`. |
| `barcode` | VARCHAR(64) | NO |  | Unique across the whole catalogue. Unique. |
| `is_primary` | TINYINT(1) | NO | `0` |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

---

## 4. Inventory and Purchasing

### warehouses

Stock locations. Exactly one row (the default warehouse) in this release.

- **Owner module:** Inventory
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(20) | NO |  | Unique. |
| `name` | VARCHAR(100) | NO |  |  |
| `address` | VARCHAR(255) | YES |  |  |
| `is_default` | TINYINT(1) | NO | `1` |  |
| `is_active` | TINYINT(1) | NO | `1` |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### suppliers

Suppliers.

- **Owner module:** Supplier
- **Deletion:** Soft delete (`deleted_at`)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(20) | NO |  | e.g. NCC0001. Unique. |
| `name` | VARCHAR(200) | NO |  |  |
| `search_name` | VARCHAR(200) | NO |  | Accent-folded name. |
| `contact_name` | VARCHAR(150) | YES |  |  |
| `phone` | VARCHAR(20) | YES |  |  |
| `email` | VARCHAR(191) | YES |  |  |
| `tax_code` | VARCHAR(20) | YES |  |  |
| `address` | VARCHAR(255) | YES |  |  |
| `note` | TEXT | YES |  |  |
| `is_active` | TINYINT(1) | NO | `1` |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |
| `deleted_at` | DATETIME | YES |  | Soft-delete marker. |

### purchase_orders

Orders placed with suppliers.

- **Owner module:** Supplier
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(30) | NO |  | e.g. PO-261128-0001. Unique. |
| `supplier_id` | BIGINT UNSIGNED | NO |  | FK → `suppliers.id`. |
| `warehouse_id` | BIGINT UNSIGNED | NO |  | FK → `warehouses.id`. |
| `status` | VARCHAR(30) | NO | `DRAFT` | DRAFT, ORDERED, PARTIALLY_RECEIVED, RECEIVED, CANCELLED. |
| `order_date` | DATE | NO |  |  |
| `expected_date` | DATE | YES |  |  |
| `subtotal_amount` | DECIMAL(15,2) | NO | `0.00` |  |
| `discount_amount` | DECIMAL(15,2) | NO | `0.00` |  |
| `total_amount` | DECIMAL(15,2) | NO | `0.00` |  |
| `note` | TEXT | YES |  |  |
| `created_by_admin_id` | BIGINT UNSIGNED | NO |  | FK → `admins.id`. |
| `ordered_at` | DATETIME | YES |  |  |
| `cancelled_at` | DATETIME | YES |  |  |
| `cancel_reason` | VARCHAR(255) | YES |  | Why the purchase order was cancelled. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### purchase_order_items

Lines of a purchase order.

- **Owner module:** Supplier
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `purchase_order_id` | BIGINT UNSIGNED | NO |  | FK → `purchase_orders.id`. |
| `product_variant_id` | BIGINT UNSIGNED | NO |  | FK → `product_variants.id`. |
| `product_variant_unit_id` | BIGINT UNSIGNED | NO |  | Purchasing unit. FK → `product_variant_units.id`. |
| `unit_name` | VARCHAR(50) | NO |  | Snapshot of the unit name. |
| `conversion_factor` | INT UNSIGNED | NO |  | Snapshot of the unit factor when the line was written. |
| `quantity` | INT UNSIGNED | NO |  | Ordered quantity in the purchasing unit. |
| `basis_quantity` | INT UNSIGNED | NO |  | quantity x conversion_factor; for comparing ordered and received when the delivery arrives in other units. |
| `received_basis_quantity` | INT UNSIGNED | NO | `0` | Received so far, in the reconciliation basis (receipt lines may use different units than the order line). |
| `unit_cost` | DECIMAL(15,4) | NO |  | Agreed cost per purchasing unit. |
| `line_total` | DECIMAL(15,2) | NO |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### goods_receipts

Goods received into stock (purchases and opening balances). Posting creates batches; a posted receipt is immutable.

- **Owner module:** Inventory
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(30) | NO |  | e.g. GR-261128-0001. Unique. |
| `type` | VARCHAR(30) | NO | `PURCHASE` | PURCHASE, OPENING_BALANCE. |
| `supplier_id` | BIGINT UNSIGNED | YES |  | NULL for opening balances. FK → `suppliers.id`. |
| `purchase_order_id` | BIGINT UNSIGNED | YES |  | FK → `purchase_orders.id`. |
| `warehouse_id` | BIGINT UNSIGNED | NO |  | FK → `warehouses.id`. |
| `status` | VARCHAR(20) | NO | `DRAFT` | DRAFT, POSTED, CANCELLED (only drafts can be cancelled). |
| `received_at` | DATETIME | YES |  | Physical receipt time. |
| `supplier_invoice_no` | VARCHAR(50) | YES |  | Supplier's invoice or delivery note number. |
| `subtotal_amount` | DECIMAL(15,2) | NO | `0.00` |  |
| `discount_amount` | DECIMAL(15,2) | NO | `0.00` |  |
| `total_amount` | DECIMAL(15,2) | NO | `0.00` |  |
| `note` | TEXT | YES |  |  |
| `created_by_admin_id` | BIGINT UNSIGNED | NO |  | FK → `admins.id`. |
| `posted_by_admin_id` | BIGINT UNSIGNED | YES |  | FK → `admins.id`. |
| `posted_at` | DATETIME | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### goods_receipt_items

Lines of a goods receipt, each in the unit actually received. One delivery of the same lot may have several lines in different units (1 carton and 24 cans); each line feeds its own unit balance of the batch.

- **Owner module:** Inventory
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `goods_receipt_id` | BIGINT UNSIGNED | NO |  | FK → `goods_receipts.id`. |
| `purchase_order_item_id` | BIGINT UNSIGNED | YES |  | FK → `purchase_order_items.id`. |
| `product_variant_id` | BIGINT UNSIGNED | NO |  | FK → `product_variants.id`. |
| `product_variant_unit_id` | BIGINT UNSIGNED | NO |  | Unit actually received. FK → `product_variant_units.id`. |
| `unit_name` | VARCHAR(50) | NO |  | Snapshot. |
| `conversion_factor` | INT UNSIGNED | NO |  | Snapshot of the unit factor at receipt. |
| `quantity` | INT UNSIGNED | NO |  | Received quantity in that unit. |
| `basis_quantity` | INT UNSIGNED | NO |  | quantity x conversion_factor (reconciliation only). |
| `unit_cost` | DECIMAL(15,4) | NO |  | Purchase cost per received unit, exactly as entered (per carton or per can). |
| `line_total` | DECIMAL(15,2) | NO |  | quantity x unit_cost, rounded. This amount enters the balance's total cost. |
| `batch_code` | VARCHAR(50) | YES |  | Supplier lot code; generated when empty. |
| `manufactured_on` | DATE | YES |  |  |
| `expires_on` | DATE | YES |  | Mandatory when the product tracks expiry. |
| `inventory_batch_id` | BIGINT UNSIGNED | YES |  | Batch the line was posted to (lines with the same lot and expiry share one batch). FK → `inventory_batches.id`. |
| `inventory_batch_balance_id` | BIGINT UNSIGNED | YES |  | Unit balance the line was posted to. FK → `inventory_batch_balances.id`. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### inventory_batches

Stock lots of a variant: lot code and expiry date, the unit of traceability and FEFO. A batch holds no quantity itself; its stock is in inventory_batch_balances, one row per unit.

- **Owner module:** Inventory
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `warehouse_id` | BIGINT UNSIGNED | NO |  | FK → `warehouses.id`. |
| `product_variant_id` | BIGINT UNSIGNED | NO |  | FK → `product_variants.id`. |
| `batch_code` | VARCHAR(50) | NO |  | Lot code, unique per variant. |
| `source_type` | VARCHAR(30) | NO |  | GOODS_RECEIPT, OPENING_BALANCE, ADJUSTMENT. |
| `source_id` | BIGINT UNSIGNED | YES |  | Id of the document that created the batch (polymorphic, no FK). |
| `manufactured_on` | DATE | YES |  |  |
| `expires_on` | DATE | YES |  | NULL = does not expire. |
| `status` | VARCHAR(20) | NO | `ACTIVE` | ACTIVE, BLOCKED (quality hold; not sellable in any unit). |
| `block_reason` | VARCHAR(255) | YES |  | Why the batch is on hold. |
| `received_at` | DATETIME | NO |  | First receipt time; FEFO tie-breaker. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### inventory_batch_balances

Stock of one unit inside one batch: the unit-specific balance. Quantities and cost are a projection of inventory_transactions. Rows are created on first receipt or conversion into that unit and are kept at zero afterwards.

- **Owner module:** Inventory
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `warehouse_id` | BIGINT UNSIGNED | NO |  | FK → `warehouses.id`. |
| `inventory_batch_id` | BIGINT UNSIGNED | NO |  | FK → `inventory_batches.id`. |
| `product_variant_id` | BIGINT UNSIGNED | NO |  | Denormalised from the batch. FK → `product_variants.id`. |
| `product_variant_unit_id` | BIGINT UNSIGNED | NO |  | The unit this balance is held in. FK → `product_variant_units.id`. |
| `conversion_factor` | INT UNSIGNED | NO |  | Copy of the unit factor (fixed once the unit has stock); lets reconciliation run without a join. |
| `on_hand_quantity` | INT UNSIGNED | NO | `0` | Whole units physically in stock. |
| `reserved_quantity` | INT UNSIGNED | NO | `0` | Held for placed but not yet issued orders. |
| `total_cost` | DECIMAL(15,2) | NO | `0.00` | Cost of the on-hand quantity. Unit cost = total_cost / on_hand_quantity. |
| `basis_on_hand_quantity` | BIGINT UNSIGNED GENERATED | NO |  | Stored generated column: on_hand_quantity x conversion_factor. Summed per batch or variant for reconciliation. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### inventory_stocks

Stock totals per variant and unit (sum of that unit's batch balances). Read by the catalogue and POS for per-unit stock state; its rows are the lock anchors that serialise stock operations.

- **Owner module:** Inventory
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `warehouse_id` | BIGINT UNSIGNED | NO |  | FK → `warehouses.id`. |
| `product_variant_id` | BIGINT UNSIGNED | NO |  | FK → `product_variants.id`. |
| `product_variant_unit_id` | BIGINT UNSIGNED | NO |  | FK → `product_variant_units.id`. |
| `on_hand_quantity` | INT UNSIGNED | NO | `0` |  |
| `reserved_quantity` | INT UNSIGNED | NO | `0` |  |
| `available_quantity` | INT UNSIGNED GENERATED | NO |  | Stored generated column: on_hand_quantity - reserved_quantity. May include stock that is blocked or past its sellable date; allocation always re-checks batches. |
| `total_cost` | DECIMAL(15,2) | NO | `0.00` | Cost of the on-hand quantity of this unit across batches. |
| `last_unit_cost` | DECIMAL(15,4) | YES |  | Purchase cost per this unit on the latest receipt. |
| `average_unit_cost` | DECIMAL(15,4) | YES |  | total_cost / on_hand_quantity. Information only; never used for cost of goods sold. |
| `last_received_at` | DATETIME | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### inventory_transactions

The stock ledger: one row for every change of a unit balance, in the unit it happened in. Never updated or deleted.

- **Owner module:** Inventory
- **Deletion:** Append-only (no update, no delete)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `warehouse_id` | BIGINT UNSIGNED | NO |  | FK → `warehouses.id`. |
| `product_variant_id` | BIGINT UNSIGNED | NO |  | FK → `product_variants.id`. |
| `inventory_batch_id` | BIGINT UNSIGNED | NO |  | FK → `inventory_batches.id`. |
| `inventory_batch_balance_id` | BIGINT UNSIGNED | NO |  | The unit balance that changed. FK → `inventory_batch_balances.id`. |
| `product_variant_unit_id` | BIGINT UNSIGNED | NO |  | Unit of the quantities on this row. FK → `product_variant_units.id`. |
| `conversion_factor` | INT UNSIGNED | NO |  | Unit factor at the time of the transaction. |
| `type` | VARCHAR(30) | NO |  | RECEIPT, RESERVE, RELEASE, SALE_ISSUE, RETURN_IN, CONVERT_OUT, CONVERT_IN, ADJUST_IN, ADJUST_OUT, WRITE_OFF. |
| `on_hand_change` | INT | NO | `0` | Signed change of on-hand quantity, in the row's unit. |
| `reserved_change` | INT | NO | `0` | Signed change of reserved quantity, in the row's unit. |
| `basis_quantity_change` | BIGINT | NO | `0` | on_hand_change x conversion_factor. The two rows of a conversion sum to zero. |
| `cost_change` | DECIMAL(15,2) | NO | `0.00` | Signed cost moved into (+) or out of (-) the balance. The two rows of a conversion sum to zero. |
| `on_hand_after` | INT UNSIGNED | NO |  | Balance on-hand after this row. |
| `reserved_after` | INT UNSIGNED | NO |  | Balance reserved after this row. |
| `total_cost_after` | DECIMAL(15,2) | NO |  | Balance total cost after this row. |
| `source_type` | VARCHAR(40) | NO |  | GOODS_RECEIPT, ORDER, ORDER_RETURN, STOCK_CONVERSION, STOCK_ADJUSTMENT. |
| `source_id` | BIGINT UNSIGNED | NO |  | Id of the source document. |
| `source_line_id` | BIGINT UNSIGNED | YES |  | Id of the source line. |
| `actor_type` | VARCHAR(20) | NO |  | ADMIN, CUSTOMER, SYSTEM. |
| `actor_id` | BIGINT UNSIGNED | YES |  |  |
| `reason` | VARCHAR(255) | YES |  | Reason or note copied from the document. |
| `occurred_at` | DATETIME | NO |  | Business time of the movement. |
| `created_at` | DATETIME | NO |  | Row creation time. |

### inventory_reservations

Stock held on a specific unit balance for a placed online order line until it is issued or cancelled. Always in the unit of the order line.

- **Owner module:** Inventory
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `order_id` | BIGINT UNSIGNED | NO |  | FK → `orders.id`. |
| `order_item_id` | BIGINT UNSIGNED | NO |  | FK → `order_items.id`. |
| `product_variant_id` | BIGINT UNSIGNED | NO |  | FK → `product_variants.id`. |
| `product_variant_unit_id` | BIGINT UNSIGNED | NO |  | Unit reserved = unit of the order line. FK → `product_variant_units.id`. |
| `inventory_batch_id` | BIGINT UNSIGNED | NO |  | FK → `inventory_batches.id`. |
| `inventory_batch_balance_id` | BIGINT UNSIGNED | NO |  | FK → `inventory_batch_balances.id`. |
| `quantity` | INT UNSIGNED | NO |  | Whole units of the order line's unit. |
| `status` | VARCHAR(20) | NO | `ACTIVE` | ACTIVE, CONSUMED (issued), RELEASED (cancelled). |
| `consumed_at` | DATETIME | YES |  |  |
| `released_at` | DATETIME | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### order_item_allocations

Stock actually issued for an order line, per batch, in the unit of the line, with the cost taken from that batch's unit balance. This is the cost-of-goods-sold record.

- **Owner module:** Inventory
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `order_id` | BIGINT UNSIGNED | NO |  | FK → `orders.id`. |
| `order_item_id` | BIGINT UNSIGNED | NO |  | FK → `order_items.id`. |
| `product_variant_id` | BIGINT UNSIGNED | NO |  | FK → `product_variants.id`. |
| `product_variant_unit_id` | BIGINT UNSIGNED | NO |  | Unit issued = unit of the order line. FK → `product_variant_units.id`. |
| `inventory_batch_id` | BIGINT UNSIGNED | NO |  | FK → `inventory_batches.id`. |
| `inventory_batch_balance_id` | BIGINT UNSIGNED | NO |  | FK → `inventory_batch_balances.id`. |
| `quantity` | INT UNSIGNED | NO |  | Whole units issued from the batch. |
| `cost_amount` | DECIMAL(15,2) | NO |  | Cost taken out of the balance for this quantity (proportional share of the balance's total cost). |
| `unit_cost` | DECIMAL(15,4) | NO |  | cost_amount / quantity, for display. |
| `returned_quantity` | INT UNSIGNED | NO | `0` | Units later returned (restocked or lost). |
| `returned_cost_amount` | DECIMAL(15,2) | NO | `0.00` | Part of cost_amount put back into stock by returns. |
| `issued_at` | DATETIME | NO |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### stock_adjustments

Stock corrections: stock-take differences, damage, expiry write-off. Not used for repacking between units (see stock_conversions).

- **Owner module:** Inventory
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(30) | NO |  | e.g. ADJ-261128-0001. Unique. |
| `warehouse_id` | BIGINT UNSIGNED | NO |  | FK → `warehouses.id`. |
| `type` | VARCHAR(30) | NO |  | STOCK_TAKE, DAMAGE, EXPIRY_WRITE_OFF, CORRECTION, OTHER. |
| `status` | VARCHAR(20) | NO | `DRAFT` | DRAFT, POSTED, CANCELLED. |
| `reason` | VARCHAR(255) | NO |  | Mandatory. |
| `note` | TEXT | YES |  |  |
| `total_cost_impact` | DECIMAL(15,2) | NO | `0.00` | Signed value of the adjustment at batch cost (negative = loss). |
| `created_by_admin_id` | BIGINT UNSIGNED | NO |  | FK → `admins.id`. |
| `posted_by_admin_id` | BIGINT UNSIGNED | YES |  | FK → `admins.id`. |
| `posted_at` | DATETIME | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### stock_adjustment_items

Lines of a stock adjustment, each for one unit balance of a batch.

- **Owner module:** Inventory
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `stock_adjustment_id` | BIGINT UNSIGNED | NO |  | FK → `stock_adjustments.id`. |
| `product_variant_id` | BIGINT UNSIGNED | NO |  | FK → `product_variants.id`. |
| `product_variant_unit_id` | BIGINT UNSIGNED | NO |  | Unit being adjusted. FK → `product_variant_units.id`. |
| `conversion_factor` | INT UNSIGNED | NO |  | Snapshot of the unit factor. |
| `inventory_batch_id` | BIGINT UNSIGNED | YES |  | Adjusted batch. NULL in a draft line that will create a new batch on posting. FK → `inventory_batches.id`. |
| `inventory_batch_balance_id` | BIGINT UNSIGNED | YES |  | Adjusted unit balance; set on posting. FK → `inventory_batch_balances.id`. |
| `quantity_before` | INT UNSIGNED | YES |  | Balance on-hand at posting. |
| `quantity_change` | INT | NO |  | Signed change in the line's unit. |
| `quantity_after` | INT UNSIGNED | YES |  | Balance on-hand after posting. |
| `unit_cost` | DECIMAL(15,4) | NO |  | Balance unit cost at posting, or the entered cost for found stock. |
| `cost_impact` | DECIMAL(15,2) | NO |  | Signed cost moved into or out of the balance. |
| `new_batch_code` | VARCHAR(50) | YES |  | For a positive adjustment that creates a batch. |
| `new_expires_on` | DATE | YES |  |  |
| `note` | VARCHAR(255) | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### stock_conversions

Stock conversion documents: explicit repacking of stock from one unit into another unit of the same variant (break a carton into cans, or combine cans into a carton). Posted atomically when created; never edited or deleted. A mistake is corrected by a reversing document.

- **Owner module:** Inventory
- **Deletion:** Append-only (no update, no delete)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(30) | NO |  | e.g. CV-261128-0001. Unique. |
| `warehouse_id` | BIGINT UNSIGNED | NO |  | FK → `warehouses.id`. |
| `reason` | VARCHAR(255) | NO |  | Mandatory, e.g. "Break carton for retail shelf", "Fulfil order ON-261128-0007". |
| `note` | TEXT | YES |  |  |
| `order_id` | BIGINT UNSIGNED | YES |  | Order the conversion was made for, when started from an order or POS shortage. FK → `orders.id`. |
| `reverses_conversion_id` | BIGINT UNSIGNED | YES |  | For a reversal: the conversion being undone. Unique, so a conversion is reversed at most once. FK → `stock_conversions.id`. Unique. |
| `idempotency_key` | VARCHAR(64) | YES |  | Client-generated key; a repeated submit returns the same document. Unique. |
| `total_cost_moved` | DECIMAL(15,2) | NO | `0.00` | Sum of the lines' cost_amount (information; batch cost is unchanged). |
| `created_by_admin_id` | BIGINT UNSIGNED | NO |  | User who performed the conversion. FK → `admins.id`. |
| `converted_at` | DATETIME | NO |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |

### stock_conversion_items

Lines of a stock conversion. Each line converts whole units of one unit into whole units of another unit inside one batch, moving the matching cost.

- **Owner module:** Inventory
- **Deletion:** Append-only (no update, no delete)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `stock_conversion_id` | BIGINT UNSIGNED | NO |  | FK → `stock_conversions.id`. |
| `line_no` | SMALLINT UNSIGNED | NO |  | Position in the document. |
| `product_variant_id` | BIGINT UNSIGNED | NO |  | Both units belong to this variant. FK → `product_variants.id`. |
| `inventory_batch_id` | BIGINT UNSIGNED | NO |  | Source and target balances are in this batch. FK → `inventory_batches.id`. |
| `source_variant_unit_id` | BIGINT UNSIGNED | NO |  | Unit taken from. FK → `product_variant_units.id`. |
| `source_unit_name` | VARCHAR(50) | NO |  | Snapshot. |
| `source_conversion_factor` | INT UNSIGNED | NO |  | Factor of the source unit at the time. |
| `source_quantity` | INT UNSIGNED | NO |  | Whole units deducted. |
| `target_variant_unit_id` | BIGINT UNSIGNED | NO |  | Unit added to. FK → `product_variant_units.id`. |
| `target_unit_name` | VARCHAR(50) | NO |  | Snapshot. |
| `target_conversion_factor` | INT UNSIGNED | NO |  | Factor of the target unit at the time. |
| `target_quantity` | INT UNSIGNED | NO |  | Whole units added. |
| `basis_quantity` | BIGINT UNSIGNED | NO |  | source_quantity x source factor = target_quantity x target factor: the quantity preserved by the conversion. |
| `cost_amount` | DECIMAL(15,2) | NO |  | Cost taken out of the source balance and added to the target balance. |
| `source_balance_id` | BIGINT UNSIGNED | NO |  | Balance deducted. FK → `inventory_batch_balances.id`. |
| `target_balance_id` | BIGINT UNSIGNED | NO |  | Balance increased. FK → `inventory_batch_balances.id`. |
| `created_at` | DATETIME | NO |  | Row creation time. |

### product_cost_histories

Purchase cost history per variant unit: one row whenever a receipt brings in stock of a unit at a cost different from the previous one.

- **Owner module:** Inventory
- **Deletion:** Append-only (no update, no delete)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `product_variant_id` | BIGINT UNSIGNED | NO |  | FK → `product_variants.id`. |
| `product_variant_unit_id` | BIGINT UNSIGNED | NO |  | Unit the cost refers to. FK → `product_variant_units.id`. |
| `conversion_factor` | INT UNSIGNED | NO |  | Unit factor at the time. |
| `unit_cost` | DECIMAL(15,4) | NO |  | Cost per that unit, as purchased. |
| `previous_unit_cost` | DECIMAL(15,4) | YES |  | Previous latest cost of the same unit. |
| `source_type` | VARCHAR(40) | NO |  | GOODS_RECEIPT, OPENING_BALANCE, STOCK_ADJUSTMENT. |
| `source_id` | BIGINT UNSIGNED | YES |  |  |
| `inventory_batch_id` | BIGINT UNSIGNED | YES |  | FK → `inventory_batches.id`. |
| `effective_at` | DATETIME | NO |  |  |
| `created_by_admin_id` | BIGINT UNSIGNED | YES |  | FK → `admins.id`. |
| `created_at` | DATETIME | NO |  | Row creation time. |

---

## 5. Sales and Orders

### carts

Online shopping carts for guests (by token) and customers. Holds no prices and no stock.

- **Owner module:** Cart
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `customer_id` | BIGINT UNSIGNED | YES |  | One cart per customer. FK → `customers.id`. Unique. |
| `session_token` | VARCHAR(64) | YES |  | Random token stored in a cookie for guest carts. Unique. |
| `coupon_code` | VARCHAR(50) | YES |  | Code entered by the shopper; validated on every quote. |
| `last_activity_at` | DATETIME | NO |  |  |
| `expires_at` | DATETIME | YES |  | Guest carts are purged after this time. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### cart_items

Lines of a cart: selling unit and quantity only.

- **Owner module:** Cart
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `cart_id` | BIGINT UNSIGNED | NO |  | FK → `carts.id`. |
| `product_variant_unit_id` | BIGINT UNSIGNED | NO |  | FK → `product_variant_units.id`. |
| `quantity` | INT UNSIGNED | NO |  | Whole units of the selling unit. Lines with different units are never merged. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### pos_shifts

Cashier shifts with opening float and cash count at closing.

- **Owner module:** POS
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(30) | NO |  | e.g. SH-261128-01. Unique. |
| `cashier_admin_id` | BIGINT UNSIGNED | NO |  | FK → `admins.id`. |
| `terminal_name` | VARCHAR(50) | YES |  | Counter/terminal label. |
| `status` | VARCHAR(20) | NO | `OPEN` | OPEN, CLOSED. |
| `open_key` | BIGINT UNSIGNED GENERATED | YES |  | Stored generated column: IF(status = 'OPEN', cashier_admin_id, NULL). Unique, so a cashier has at most one open shift. Unique. |
| `opened_at` | DATETIME | NO |  |  |
| `opening_float` | DECIMAL(15,2) | NO | `0.00` | Cash in the drawer at opening. |
| `closed_at` | DATETIME | YES |  |  |
| `expected_cash_amount` | DECIMAL(15,2) | YES |  | Float + cash sales + pay-ins - cash refunds - pay-outs. |
| `counted_cash_amount` | DECIMAL(15,2) | YES |  | Cash counted at closing. |
| `cash_difference` | DECIMAL(15,2) | YES |  | counted - expected. |
| `closed_by_admin_id` | BIGINT UNSIGNED | YES |  | FK → `admins.id`. |
| `note` | VARCHAR(500) | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### pos_cash_movements

Cash put into or taken out of the drawer during a shift, other than sales.

- **Owner module:** POS
- **Deletion:** Append-only (no update, no delete)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `pos_shift_id` | BIGINT UNSIGNED | NO |  | FK → `pos_shifts.id`. |
| `type` | VARCHAR(20) | NO |  | PAY_IN, PAY_OUT. |
| `amount` | DECIMAL(15,2) | NO |  | Positive amount. |
| `reason` | VARCHAR(255) | NO |  | Mandatory explanation. |
| `created_by_admin_id` | BIGINT UNSIGNED | NO |  | FK → `admins.id`. |
| `created_at` | DATETIME | NO |  | Row creation time. |

### pos_held_bills

Parked POS bills. Drafts only: no prices are trusted and no stock is held.

- **Owner module:** POS
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `cashier_admin_id` | BIGINT UNSIGNED | NO |  | FK → `admins.id`. |
| `pos_shift_id` | BIGINT UNSIGNED | YES |  | FK → `pos_shifts.id`. |
| `customer_id` | BIGINT UNSIGNED | YES |  | FK → `customers.id`. |
| `label` | VARCHAR(100) | YES |  | Note to recognise the bill. |
| `payload` | JSON | NO |  | Draft lines (selling unit id, quantity) and requested discounts. |
| `status` | VARCHAR(20) | NO | `HELD` | HELD, RESUMED, DISCARDED. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### orders

Sales orders from both channels with commercial snapshots and four independent status dimensions. Never deleted.

- **Owner module:** Order
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(30) | NO |  | e.g. ON-261128-0001, POS-261128-0001. Unique. |
| `channel` | VARCHAR(20) | NO |  | ONLINE, POS. |
| `customer_id` | BIGINT UNSIGNED | NO |  | Registered customer or the walk-in customer. FK → `customers.id`. |
| `is_walk_in` | TINYINT(1) | NO | `0` | Snapshot: 1 = sold to the walk-in customer. |
| `customer_group_id` | BIGINT UNSIGNED | NO |  | Group at the time of sale. FK → `customer_groups.id`. |
| `customer_group_code` | VARCHAR(30) | NO |  | Snapshot. |
| `price_list_id` | BIGINT UNSIGNED | NO |  | Price list resolved for the buyer at the time of sale. FK → `price_lists.id`. |
| `price_list_code` | VARCHAR(30) | NO |  | Snapshot. |
| `customer_name` | VARCHAR(150) | NO |  | Snapshot. |
| `customer_phone` | VARCHAR(20) | YES |  | Snapshot. |
| `customer_email` | VARCHAR(191) | YES |  | Snapshot. |
| `fulfillment_method` | VARCHAR(20) | NO |  | DELIVERY, PICKUP, COUNTER (POS hand-over). |
| `shipping_receiver_name` | VARCHAR(150) | YES |  | Address snapshot (delivery orders). |
| `shipping_receiver_phone` | VARCHAR(20) | YES |  |  |
| `shipping_province_code` | VARCHAR(10) | YES |  |  |
| `shipping_province_name` | VARCHAR(100) | YES |  |  |
| `shipping_ward_code` | VARCHAR(10) | YES |  |  |
| `shipping_ward_name` | VARCHAR(100) | YES |  |  |
| `shipping_address_line` | VARCHAR(255) | YES |  |  |
| `status` | VARCHAR(20) | NO |  | PENDING, CONFIRMED, PROCESSING, READY, SHIPPING, COMPLETED, CANCELLED. |
| `payment_status` | VARCHAR(30) | NO | `UNPAID` | UNPAID, PARTIALLY_PAID, PAID, PARTIALLY_REFUNDED, REFUNDED. |
| `inventory_status` | VARCHAR(30) | NO | `NOT_ALLOCATED` | NOT_ALLOCATED, RESERVED, ISSUED, RELEASED, PARTIALLY_RETURNED, RETURNED. |
| `debt_status` | VARCHAR(20) | NO | `NONE` | NONE, OUTSTANDING, SETTLED, WRITTEN_OFF. |
| `payment_method_code` | VARCHAR(30) | NO |  | Payment arrangement chosen at checkout: CASH, COD, BANK_TRANSFER, MOMO, ZALOPAY, CREDIT, MIXED. |
| `items_subtotal` | DECIMAL(15,2) | NO |  | Sum of line_subtotal (quantity x unit price). |
| `items_discount_total` | DECIMAL(15,2) | NO | `0.00` | Sum of line discounts. |
| `order_discount_amount` | DECIMAL(15,2) | NO | `0.00` | Order-level discount (coupon, bill discount). |
| `shipping_fee` | DECIMAL(15,2) | NO | `0.00` | Shipping charged to the customer. |
| `grand_total` | DECIMAL(15,2) | NO |  | items_subtotal - items_discount_total - order_discount_amount + shipping_fee. |
| `paid_amount` | DECIMAL(15,2) | NO | `0.00` | Cached: money received for this order (direct payments + debt repayments allocated to it). |
| `refunded_amount` | DECIMAL(15,2) | NO | `0.00` | Cached: money paid back. |
| `credit_amount` | DECIMAL(15,2) | NO | `0.00` | Amount posted to the customer's debt for this order. |
| `returned_amount` | DECIMAL(15,2) | NO | `0.00` | Cached: value of returned goods (net revenue reversed). |
| `cost_total` | DECIMAL(15,2) | NO | `0.00` | Cost of goods issued (sum of allocations). Set at issue. |
| `coupon_code` | VARCHAR(50) | YES |  | Snapshot. |
| `customer_note` | VARCHAR(500) | YES |  | Note typed by the customer at checkout. |
| `internal_note` | TEXT | YES |  | Staff-only note. |
| `pos_shift_id` | BIGINT UNSIGNED | YES |  | FK → `pos_shifts.id`. |
| `created_by_admin_id` | BIGINT UNSIGNED | YES |  | Cashier or staff who entered the order; NULL = placed by the customer. FK → `admins.id`. |
| `idempotency_key` | VARCHAR(64) | YES |  | Client-generated key; a repeated submit returns the same order. Unique. |
| `placed_at` | DATETIME | NO |  |  |
| `payment_expires_at` | DATETIME | YES |  | Deadline for online gateway payment; the order is auto-cancelled afterwards. |
| `confirmed_at` | DATETIME | YES |  |  |
| `shipped_at` | DATETIME | YES |  | Stock issue time for delivery orders. |
| `completed_at` | DATETIME | YES |  | Hand-over time. |
| `revenue_date` | DATE | YES |  | Business date on which revenue and COGS are recognised (= date of completed_at). |
| `cancelled_at` | DATETIME | YES |  |  |
| `cancel_reason` | VARCHAR(255) | YES |  | Mandatory when cancelled. |
| `cancelled_by_type` | VARCHAR(20) | YES |  | CUSTOMER, ADMIN, SYSTEM. |
| `cancelled_by_id` | BIGINT UNSIGNED | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### order_items

Order lines with full product, price and cost snapshots. Immutable after placement except return and cost fields.

- **Owner module:** Order
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `order_id` | BIGINT UNSIGNED | NO |  | FK → `orders.id`. |
| `line_no` | SMALLINT UNSIGNED | NO |  | Position in the order. |
| `product_id` | BIGINT UNSIGNED | NO |  | FK → `products.id`. |
| `product_variant_id` | BIGINT UNSIGNED | NO |  | FK → `product_variants.id`. |
| `product_variant_unit_id` | BIGINT UNSIGNED | NO |  | Selling unit chosen by the buyer or cashier; stock is allocated in this unit. FK → `product_variant_units.id`. |
| `product_name` | VARCHAR(255) | NO |  | Snapshot. |
| `variant_name` | VARCHAR(255) | YES |  | Snapshot. |
| `sku` | VARCHAR(64) | NO |  | Snapshot (unit SKU, or the variant SKU when the unit has none). |
| `unit_name` | VARCHAR(50) | NO |  | Snapshot. |
| `conversion_factor` | INT UNSIGNED | NO |  | Snapshot of the unit factor at the time of sale. |
| `quantity` | INT UNSIGNED | NO |  | Whole units of the selling unit. |
| `basis_quantity` | INT UNSIGNED | NO |  | quantity x conversion_factor. For reports that compare units; inventory is NOT allocated in this figure. |
| `price_list_id` | BIGINT UNSIGNED | NO |  | List that actually supplied the price (the base list after a fallback). FK → `price_lists.id`. |
| `price_list_item_id` | BIGINT UNSIGNED | YES |  | Exact price row used. FK → `price_list_items.id`. |
| `tier_min_quantity` | INT UNSIGNED | YES |  | Tier applied. |
| `reference_price` | DECIMAL(15,2) | YES |  | Base-list unit price at the time (for the strike-through display). |
| `unit_price` | DECIMAL(15,2) | NO |  | Resolved unit price before discounts. |
| `line_subtotal` | DECIMAL(15,2) | NO |  | quantity x unit_price. |
| `discount_amount` | DECIMAL(15,2) | NO | `0.00` | Line-level discounts. |
| `line_total` | DECIMAL(15,2) | NO |  | line_subtotal - discount_amount. |
| `allocated_order_discount` | DECIMAL(15,2) | NO | `0.00` | Share of the order-level discount, pro rata. |
| `net_amount` | DECIMAL(15,2) | NO |  | line_total - allocated_order_discount: the line's net revenue. |
| `cost_total` | DECIMAL(15,2) | YES |  | Cost of goods of the line (sum of its allocations, from the batches and unit actually issued). NULL until stock is issued. |
| `returned_quantity` | INT UNSIGNED | NO | `0` | Selling units returned so far. |
| `returned_amount` | DECIMAL(15,2) | NO | `0.00` | Net revenue reversed by returns. |
| `price_explanation` | JSON | YES |  | How the price was resolved (list, tier, fallback, promotions). |
| `note` | VARCHAR(255) | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### order_discounts

Every discount applied to an order or a line, with its source.

- **Owner module:** Order
- **Deletion:** Append-only (no update, no delete)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `order_id` | BIGINT UNSIGNED | NO |  | FK → `orders.id`. |
| `order_item_id` | BIGINT UNSIGNED | YES |  | NULL = order-level discount. FK → `order_items.id`. |
| `source_type` | VARCHAR(30) | NO |  | COUPON, CAMPAIGN, MANUAL, FREE_SHIPPING. |
| `promotion_id` | BIGINT UNSIGNED | YES |  | FK → `promotions.id`. |
| `coupon_id` | BIGINT UNSIGNED | YES |  | FK → `coupons.id`. |
| `code` | VARCHAR(50) | YES |  | Snapshot of the coupon code. |
| `description` | VARCHAR(255) | NO |  | Snapshot of the promotion name or manual reason. |
| `amount` | DECIMAL(15,2) | NO |  | Positive discount amount. |
| `applied_by_admin_id` | BIGINT UNSIGNED | YES |  | Staff who gave a manual discount. FK → `admins.id`. |
| `created_at` | DATETIME | NO |  | Row creation time. |

### order_status_histories

Timeline of order status changes.

- **Owner module:** Order
- **Deletion:** Append-only (no update, no delete)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `order_id` | BIGINT UNSIGNED | NO |  | FK → `orders.id`. |
| `from_status` | VARCHAR(20) | YES |  | NULL for the creation row. |
| `to_status` | VARCHAR(20) | NO |  | New order status. |
| `actor_type` | VARCHAR(20) | NO |  | CUSTOMER, ADMIN, SYSTEM. |
| `actor_id` | BIGINT UNSIGNED | YES |  |  |
| `actor_name` | VARCHAR(150) | YES |  | Snapshot. |
| `note` | VARCHAR(500) | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |

### order_returns

Return documents against completed orders.

- **Owner module:** Order
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(30) | NO |  | e.g. RT-261128-0001. Unique. |
| `order_id` | BIGINT UNSIGNED | NO |  | FK → `orders.id`. |
| `status` | VARCHAR(20) | NO | `PENDING` | PENDING, COMPLETED, CANCELLED. |
| `reason` | VARCHAR(500) | NO |  | Why the goods were returned. |
| `goods_amount` | DECIMAL(15,2) | NO | `0.00` | Net value of returned goods = revenue reversed. |
| `credit_reduction_amount` | DECIMAL(15,2) | NO | `0.00` | Part of goods_amount used to reduce the order's outstanding debt. |
| `refund_amount` | DECIMAL(15,2) | NO | `0.00` | Part of goods_amount to be paid back in money. |
| `cost_reversed_amount` | DECIMAL(15,2) | NO | `0.00` | COGS reversed for restocked goods. |
| `loss_amount` | DECIMAL(15,2) | NO | `0.00` | Cost of returned goods that could not be restocked. |
| `note` | TEXT | YES |  |  |
| `created_by_admin_id` | BIGINT UNSIGNED | NO |  | FK → `admins.id`. |
| `completed_by_admin_id` | BIGINT UNSIGNED | YES |  | FK → `admins.id`. |
| `completed_at` | DATETIME | YES |  |  |
| `return_date` | DATE | YES |  | Business date on which the return affects revenue. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### order_return_items

Lines of a return.

- **Owner module:** Order
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `order_return_id` | BIGINT UNSIGNED | NO |  | FK → `order_returns.id`. |
| `order_item_id` | BIGINT UNSIGNED | NO |  | FK → `order_items.id`. |
| `quantity` | INT UNSIGNED | NO |  | Selling units returned (the unit of the order line). |
| `basis_quantity` | INT UNSIGNED | NO |  | quantity x the conversion factor of the order line. |
| `item_condition` | VARCHAR(20) | NO |  | SELLABLE (restocked), DAMAGED (not restocked). |
| `unit_refund_amount` | DECIMAL(15,2) | NO |  | Net unit price actually paid on the line. |
| `refund_amount` | DECIMAL(15,2) | NO |  |  |
| `cost_amount` | DECIMAL(15,2) | NO | `0.00` | Cost of the returned quantity, from the original allocations. |
| `reason` | VARCHAR(255) | YES |  | Line-specific reason. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

---

## 6. Payments and Credit

### payment_methods

Payment methods and where they are offered.

- **Owner module:** Payment
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(30) | NO |  | CASH, BANK_TRANSFER, MOMO, ZALOPAY. Unique. |
| `name` | VARCHAR(100) | NO |  |  |
| `type` | VARCHAR(30) | NO |  | CASH, MANUAL_TRANSFER, GATEWAY. |
| `is_enabled_online` | TINYINT(1) | NO | `1` |  |
| `is_enabled_pos` | TINYINT(1) | NO | `1` |  |
| `instructions` | TEXT | YES |  | Text shown to the customer (e.g. bank account). |
| `sort_order` | INT | NO | `0` |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### payments

Every movement of real money: order payments, debt repayments and refunds. One row per attempt. A succeeded row is never changed or deleted.

- **Owner module:** Payment
- **Deletion:** Append-only (no update, no delete)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(30) | NO |  | e.g. PM-261128-0001. Unique. |
| `direction` | VARCHAR(10) | NO |  | IN (received), OUT (paid back). |
| `purpose` | VARCHAR(30) | NO |  | ORDER_PAYMENT, DEBT_REPAYMENT, REFUND. |
| `customer_id` | BIGINT UNSIGNED | NO |  | FK → `customers.id`. |
| `order_id` | BIGINT UNSIGNED | YES |  | Order paid or refunded. NULL for a debt repayment (it is allocated through the credit ledger). FK → `orders.id`. |
| `refund_id` | BIGINT UNSIGNED | YES |  | Refund document this OUT payment fulfils. FK → `refunds.id`. |
| `original_payment_id` | BIGINT UNSIGNED | YES |  | For a refund: the payment being returned. FK → `payments.id`. |
| `payment_method_id` | BIGINT UNSIGNED | NO |  | FK → `payment_methods.id`. |
| `amount` | DECIMAL(15,2) | NO |  | Always positive; direction gives the sign. |
| `status` | VARCHAR(20) | NO |  | PENDING, SUCCEEDED, FAILED, CANCELLED, EXPIRED. |
| `reference_no` | VARCHAR(100) | YES |  | Bank reference or gateway transaction id. |
| `tendered_amount` | DECIMAL(15,2) | YES |  | Cash handed over (POS). |
| `change_amount` | DECIMAL(15,2) | YES |  | Change returned (POS). |
| `pos_shift_id` | BIGINT UNSIGNED | YES |  | FK → `pos_shifts.id`. |
| `received_by_admin_id` | BIGINT UNSIGNED | YES |  | Staff who recorded/confirmed the money. FK → `admins.id`. |
| `idempotency_key` | VARCHAR(64) | YES |  | Prevents double posting of the same payment request. Unique. |
| `paid_at` | DATETIME | YES |  | When the money was received/paid. |
| `business_date` | DATE | YES |  | Date of paid_at; drives cash reports. |
| `failure_reason` | VARCHAR(255) | YES |  |  |
| `note` | VARCHAR(500) | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### payment_gateway_transactions

Requests sent to MoMo/ZaloPay for a payment and their results.

- **Owner module:** Payment
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `payment_id` | BIGINT UNSIGNED | NO |  | FK → `payments.id`. |
| `gateway` | VARCHAR(20) | NO |  | MOMO, ZALOPAY. |
| `merchant_ref` | VARCHAR(64) | NO |  | Our unique reference sent to the gateway. Unique. |
| `gateway_transaction_id` | VARCHAR(100) | YES |  | Id assigned by the gateway. |
| `request_type` | VARCHAR(20) | NO | `PAY` | PAY, QUERY, REFUND. |
| `amount` | DECIMAL(15,2) | NO |  | Amount requested from the gateway. |
| `status` | VARCHAR(20) | NO |  | CREATED, PENDING, SUCCEEDED, FAILED, EXPIRED. |
| `pay_url` | VARCHAR(1000) | YES |  | Redirect/QR URL returned by the gateway. |
| `result_code` | VARCHAR(30) | YES |  |  |
| `result_message` | VARCHAR(255) | YES |  |  |
| `request_payload` | JSON | YES |  | Sent data (secrets removed). |
| `response_payload` | JSON | YES |  | Gateway response. |
| `expires_at` | DATETIME | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### payment_gateway_callbacks

Raw log of gateway callbacks (IPN). Guarantees each callback is processed once.

- **Owner module:** Payment
- **Deletion:** Append-only (no update, no delete)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `gateway` | VARCHAR(20) | NO |  | MOMO, ZALOPAY. |
| `merchant_ref` | VARCHAR(64) | YES |  | Our reference extracted from the payload. |
| `gateway_transaction_id` | VARCHAR(100) | YES |  |  |
| `payload_hash` | CHAR(64) | NO |  | SHA-256 of the raw payload; with the gateway it makes duplicates detectable. |
| `payload` | JSON | NO |  | Raw callback body. |
| `signature_valid` | TINYINT(1) | NO |  | 1 = signature verified. |
| `status` | VARCHAR(30) | NO |  | RECEIVED, PROCESSED, DUPLICATE, REJECTED. |
| `error_message` | VARCHAR(500) | YES |  |  |
| `received_at` | DATETIME | NO |  |  |
| `processed_at` | DATETIME | YES |  |  |

### refunds

Refund obligations: money owed back to a customer after a cancellation, return or overpayment. Fulfilled by OUT payments.

- **Owner module:** Payment
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(30) | NO |  | e.g. RF-261128-0001. Unique. |
| `order_id` | BIGINT UNSIGNED | NO |  | FK → `orders.id`. |
| `order_return_id` | BIGINT UNSIGNED | YES |  | FK → `order_returns.id`. |
| `customer_id` | BIGINT UNSIGNED | NO |  | FK → `customers.id`. |
| `reason_type` | VARCHAR(30) | NO |  | CANCELLATION, RETURN, OVERPAYMENT. |
| `amount` | DECIMAL(15,2) | NO |  | Amount owed back. |
| `refunded_amount` | DECIMAL(15,2) | NO | `0.00` | Cached: sum of succeeded OUT payments. |
| `status` | VARCHAR(20) | NO | `PENDING` | PENDING, COMPLETED, CANCELLED. |
| `note` | VARCHAR(500) | YES |  |  |
| `created_by_admin_id` | BIGINT UNSIGNED | YES |  | FK → `admins.id`. |
| `completed_at` | DATETIME | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### customer_credit_accounts

One debt account per credit customer. balance is a projection of credit_transactions.

- **Owner module:** Credit
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `customer_id` | BIGINT UNSIGNED | NO |  | FK → `customers.id`. Unique. |
| `balance` | DECIMAL(15,2) | NO | `0.00` | Amount the customer currently owes. |
| `total_charged` | DECIMAL(15,2) | NO | `0.00` | Lifetime debt posted. |
| `total_settled` | DECIMAL(15,2) | NO | `0.00` | Lifetime debt reduced (repayments, returns, write-offs). |
| `last_sequence_no` | INT UNSIGNED | NO | `0` | Sequence of the latest transaction. |
| `last_transaction_at` | DATETIME | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### credit_transactions

The customer debt ledger. Append-only; mistakes are corrected by a REVERSAL row.

- **Owner module:** Credit
- **Deletion:** Append-only (no update, no delete)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(30) | NO |  | e.g. CT-261128-0001. Unique. |
| `credit_account_id` | BIGINT UNSIGNED | NO |  | FK → `customer_credit_accounts.id`. |
| `customer_id` | BIGINT UNSIGNED | NO |  | Denormalised for reporting. FK → `customers.id`. |
| `sequence_no` | INT UNSIGNED | NO |  | Gapless sequence within the account; fixes the order of the running balance. |
| `type` | VARCHAR(30) | NO |  | ORDER_CHARGE, PAYMENT, RETURN_CREDIT, ADJUSTMENT_INCREASE, ADJUSTMENT_DECREASE, WRITE_OFF, REVERSAL. |
| `amount` | DECIMAL(15,2) | NO |  | Signed: positive increases the debt, negative reduces it. |
| `balance_after` | DECIMAL(15,2) | NO |  | Account balance after this row. |
| `order_id` | BIGINT UNSIGNED | YES |  | Order charged, for ORDER_CHARGE. FK → `orders.id`. |
| `payment_id` | BIGINT UNSIGNED | YES |  | Money received, for PAYMENT. FK → `payments.id`. |
| `order_return_id` | BIGINT UNSIGNED | YES |  | For RETURN_CREDIT. FK → `order_returns.id`. |
| `reverses_transaction_id` | BIGINT UNSIGNED | YES |  | For REVERSAL: the row being cancelled. Unique, so a row is reversed at most once. FK → `credit_transactions.id`. Unique. |
| `reason` | VARCHAR(500) | YES |  | Mandatory for adjustments, write-offs and reversals. |
| `created_by_admin_id` | BIGINT UNSIGNED | YES |  | NULL = posted by the system during a sale. FK → `admins.id`. |
| `occurred_at` | DATETIME | NO |  |  |
| `business_date` | DATE | NO |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |

### customer_debts

Open items (receivables): one per order sold on credit, plus opening balances and manual increases. Repayments are allocated to these rows.

- **Owner module:** Credit
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `credit_account_id` | BIGINT UNSIGNED | NO |  | FK → `customer_credit_accounts.id`. |
| `customer_id` | BIGINT UNSIGNED | NO |  | FK → `customers.id`. |
| `source_type` | VARCHAR(20) | NO | `ORDER` | ORDER (sale on credit), OPENING_BALANCE (debt carried over when the system starts), ADJUSTMENT (manual increase). |
| `order_id` | BIGINT UNSIGNED | YES |  | Order sold on credit; unique, so one receivable per order. NULL for opening balances and manual increases. FK → `orders.id`. Unique. |
| `opening_transaction_id` | BIGINT UNSIGNED | NO |  | The ORDER_CHARGE ledger row. FK → `credit_transactions.id`. |
| `original_amount` | DECIMAL(15,2) | NO |  |  |
| `settled_amount` | DECIMAL(15,2) | NO | `0.00` | Cached: sum of credit_allocations. |
| `outstanding_amount` | DECIMAL(15,2) GENERATED | NO |  | Stored generated column: original_amount - settled_amount. |
| `status` | VARCHAR(20) | NO | `OPEN` | OPEN, SETTLED, WRITTEN_OFF. |
| `opened_at` | DATETIME | NO |  | Start of ageing. |
| `due_date` | DATE | YES |  | Optional agreed date. |
| `settled_at` | DATETIME | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### credit_allocations

How a debt-reducing ledger row (repayment, return credit, write-off, adjustment) was applied to individual receivables.

- **Owner module:** Credit
- **Deletion:** Append-only (no update, no delete)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `credit_transaction_id` | BIGINT UNSIGNED | NO |  | FK → `credit_transactions.id`. |
| `customer_debt_id` | BIGINT UNSIGNED | NO |  | FK → `customer_debts.id`. |
| `amount` | DECIMAL(15,2) | NO |  | Positive reduces the receivable; negative (reversal) restores it. |
| `created_at` | DATETIME | NO |  | Row creation time. |

---

## 7. Marketing and System

### promotions

Promotion rules: coupon promotions, scheduled sale campaigns and free-shipping rules.

- **Owner module:** Promotion
- **Deletion:** Soft delete (`deleted_at`)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `code` | VARCHAR(50) | NO |  | Internal code. Unique. |
| `name` | VARCHAR(150) | NO |  |  |
| `description` | VARCHAR(500) | YES |  |  |
| `type` | VARCHAR(30) | NO |  | COUPON (needs a code), CAMPAIGN (automatic), FREE_SHIPPING. |
| `discount_type` | VARCHAR(30) | NO |  | PERCENT, FIXED_AMOUNT, FIXED_PRICE, FREE_SHIPPING. |
| `discount_value` | DECIMAL(15,2) | NO | `0.00` | Percent, amount or price depending on discount_type. |
| `max_discount_amount` | DECIMAL(15,2) | YES |  | Cap for percentage discounts. |
| `min_order_amount` | DECIMAL(15,2) | NO | `0.00` | Minimum merchandise value. |
| `applies_to` | VARCHAR(20) | NO | `ORDER` | ORDER (whole order) or ITEMS (targets in promotion_targets). |
| `channel` | VARCHAR(20) | NO | `BOTH` | ONLINE, POS, BOTH. |
| `applies_to_all_groups` | TINYINT(1) | NO | `0` | 0 = only groups listed in promotion_customer_groups. |
| `is_stackable` | TINYINT(1) | NO | `0` | 1 = may combine with other promotions. |
| `priority` | INT | NO | `0` | Higher is evaluated first. |
| `starts_at` | DATETIME | NO |  |  |
| `ends_at` | DATETIME | YES |  |  |
| `usage_limit_total` | INT UNSIGNED | YES |  | Maximum uses overall; NULL = unlimited. |
| `usage_limit_per_customer` | INT UNSIGNED | YES |  | Maximum uses per customer; NULL = unlimited. |
| `used_count` | INT UNSIGNED | NO | `0` | Cached count of applied usages. |
| `is_active` | TINYINT(1) | NO | `1` |  |
| `created_by_admin_id` | BIGINT UNSIGNED | YES |  | FK → `admins.id`. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |
| `deleted_at` | DATETIME | YES |  | Soft-delete marker. |

### coupons

Coupon codes belonging to a coupon promotion.

- **Owner module:** Promotion
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `promotion_id` | BIGINT UNSIGNED | NO |  | FK → `promotions.id`. |
| `code` | VARCHAR(50) | NO |  | Code typed by the shopper (stored upper-case). Unique. |
| `usage_limit` | INT UNSIGNED | YES |  | Limit for this code. |
| `used_count` | INT UNSIGNED | NO | `0` | Cached count of applied usages. |
| `is_active` | TINYINT(1) | NO | `1` |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### promotion_targets

Products, variants, categories or brands a promotion applies to or excludes.

- **Owner module:** Promotion
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `promotion_id` | BIGINT UNSIGNED | NO |  | FK → `promotions.id`. |
| `target_type` | VARCHAR(20) | NO |  | PRODUCT, VARIANT, CATEGORY, BRAND. |
| `target_id` | BIGINT UNSIGNED | NO |  | Id in the table given by target_type (polymorphic, no FK). |
| `is_excluded` | TINYINT(1) | NO | `0` | 1 = excluded from the promotion. |
| `created_at` | DATETIME | NO |  | Row creation time. |

### promotion_customer_groups

Customer groups eligible for a promotion.

- **Owner module:** Promotion
- **Deletion:** Hard delete allowed
- **Primary key:** `promotion_id`, `customer_group_id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `promotion_id` | BIGINT UNSIGNED | NO |  | FK → `promotions.id`. |
| `customer_group_id` | BIGINT UNSIGNED | NO |  | FK → `customer_groups.id`. |

### promotion_usages

Use of a promotion by an order. Enforces usage limits and is reverted when the order is cancelled.

- **Owner module:** Promotion
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `promotion_id` | BIGINT UNSIGNED | NO |  | FK → `promotions.id`. |
| `coupon_id` | BIGINT UNSIGNED | YES |  | FK → `coupons.id`. |
| `customer_id` | BIGINT UNSIGNED | NO |  | FK → `customers.id`. |
| `order_id` | BIGINT UNSIGNED | NO |  | FK → `orders.id`. |
| `discount_amount` | DECIMAL(15,2) | NO |  |  |
| `status` | VARCHAR(20) | NO | `APPLIED` | APPLIED, REVERTED. |
| `used_at` | DATETIME | NO |  |  |
| `reverted_at` | DATETIME | YES |  |  |

### sliders

Homepage hero slides.

- **Owner module:** Slider
- **Deletion:** Soft delete (`deleted_at`)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `title` | VARCHAR(255) | NO |  |  |
| `subtitle` | VARCHAR(255) | YES |  |  |
| `description` | VARCHAR(500) | YES |  |  |
| `badge_text` | VARCHAR(50) | YES |  | e.g. -50%. |
| `price_text` | VARCHAR(50) | YES |  |  |
| `image_path` | VARCHAR(255) | NO |  |  |
| `mobile_image_path` | VARCHAR(255) | YES |  |  |
| `button_text` | VARCHAR(50) | YES |  |  |
| `link_type` | VARCHAR(20) | NO | `URL` | URL, PRODUCT, CATEGORY, PROMOTION. |
| `link_target_id` | BIGINT UNSIGNED | YES |  | Id of the linked record (polymorphic). |
| `link_url` | VARCHAR(500) | YES |  |  |
| `sort_order` | INT | NO | `0` |  |
| `starts_at` | DATETIME | YES |  |  |
| `ends_at` | DATETIME | YES |  |  |
| `is_active` | TINYINT(1) | NO | `1` |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |
| `deleted_at` | DATETIME | YES |  | Soft-delete marker. |

### banners

Promotional banners in fixed storefront positions.

- **Owner module:** Slider
- **Deletion:** Soft delete (`deleted_at`)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `position` | VARCHAR(30) | NO |  | HOME_TILE, HOME_WIDE, CATEGORY_TOP... |
| `title` | VARCHAR(255) | NO |  |  |
| `subtitle` | VARCHAR(500) | YES |  |  |
| `image_path` | VARCHAR(255) | NO |  |  |
| `background_color` | CHAR(7) | YES |  | Tile background colour. |
| `button_text` | VARCHAR(50) | YES |  |  |
| `link_type` | VARCHAR(20) | NO | `URL` | URL, PRODUCT, CATEGORY, PROMOTION. |
| `link_target_id` | BIGINT UNSIGNED | YES |  |  |
| `link_url` | VARCHAR(500) | YES |  |  |
| `sort_order` | INT | NO | `0` |  |
| `starts_at` | DATETIME | YES |  |  |
| `ends_at` | DATETIME | YES |  |  |
| `is_active` | TINYINT(1) | NO | `1` |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |
| `deleted_at` | DATETIME | YES |  | Soft-delete marker. |

### pages

Static content pages (about, policies, contact).

- **Owner module:** Setting
- **Deletion:** Soft delete (`deleted_at`)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `slug` | VARCHAR(191) | NO |  | Unique. |
| `title` | VARCHAR(255) | NO |  |  |
| `content` | LONGTEXT | YES |  | Sanitised rich text. |
| `is_published` | TINYINT(1) | NO | `0` |  |
| `meta_title` | VARCHAR(255) | YES |  |  |
| `meta_description` | VARCHAR(500) | YES |  |  |
| `updated_by_admin_id` | BIGINT UNSIGNED | YES |  | FK → `admins.id`. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |
| `deleted_at` | DATETIME | YES |  | Soft-delete marker. |

### notifications

In-app notifications (Laravel database notification channel) for admins and customers.

- **Owner module:** Notification
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | CHAR(36) | NO |  | UUID primary key (Laravel convention). |
| `type` | VARCHAR(191) | NO |  | Notification class. |
| `notifiable_type` | VARCHAR(100) | NO |  | ADMIN or CUSTOMER morph alias. |
| `notifiable_id` | BIGINT UNSIGNED | NO |  |  |
| `data` | JSON | NO |  | Title, message, link, related record. |
| `read_at` | DATETIME | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### notification_templates

Editable message templates per event and channel.

- **Owner module:** Notification
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `event` | VARCHAR(60) | NO |  | e.g. ORDER_PAID, ORDER_PLACED, LOW_STOCK. |
| `channel` | VARCHAR(20) | NO |  | EMAIL, ZALO, IN_APP. |
| `audience` | VARCHAR(20) | NO |  | ADMIN, CUSTOMER. |
| `subject` | VARCHAR(255) | YES |  |  |
| `body` | TEXT | NO |  | Template with placeholders. |
| `provider_template_id` | VARCHAR(100) | YES |  | Zalo ZNS template id. |
| `is_active` | TINYINT(1) | NO | `1` |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### notification_logs

Delivery log of outbound notifications (email, Zalo) with retry state.

- **Owner module:** Notification
- **Deletion:** Never deleted (state changes only)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `event` | VARCHAR(60) | NO |  | Business event, e.g. ORDER_PAID. |
| `channel` | VARCHAR(20) | NO |  | EMAIL, ZALO. |
| `recipient` | VARCHAR(191) | NO |  | Email address, phone or Zalo user id. |
| `subject` | VARCHAR(255) | YES |  |  |
| `payload` | JSON | YES |  | Rendered content / variables. |
| `related_type` | VARCHAR(40) | YES |  | e.g. ORDER. |
| `related_id` | BIGINT UNSIGNED | YES |  |  |
| `dedupe_key` | VARCHAR(191) | YES |  | event + channel + recipient + related record; stops the same notification being sent twice. Unique. |
| `status` | VARCHAR(20) | NO | `QUEUED` | QUEUED, SENT, FAILED. |
| `attempts` | TINYINT UNSIGNED | NO | `0` | Delivery attempts so far. |
| `provider_message_id` | VARCHAR(100) | YES |  |  |
| `error_message` | VARCHAR(500) | YES |  |  |
| `sent_at` | DATETIME | YES |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### settings

Typed key-value configuration.

- **Owner module:** Setting
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `group` | VARCHAR(50) | NO |  | store, order, shipping, payment, inventory, notification, receipt... |
| `key` | VARCHAR(100) | NO |  | Setting name, unique within its group. |
| `value` | TEXT | YES |  |  |
| `type` | VARCHAR(20) | NO | `STRING` | STRING, INT, DECIMAL, BOOL, JSON. |
| `is_encrypted` | TINYINT(1) | NO | `0` | 1 = value is encrypted at rest (gateway secrets). |
| `description` | VARCHAR(255) | YES |  |  |
| `updated_by_admin_id` | BIGINT UNSIGNED | YES |  | FK → `admins.id`. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### audit_logs

Record of important administrative changes.

- **Owner module:** Shared
- **Deletion:** Append-only (no update, no delete)
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `actor_type` | VARCHAR(20) | NO |  | ADMIN, CUSTOMER, SYSTEM. |
| `actor_id` | BIGINT UNSIGNED | YES |  |  |
| `actor_name` | VARCHAR(150) | YES |  | Snapshot. |
| `module` | VARCHAR(50) | NO |  | Module that performed the action. |
| `action` | VARCHAR(100) | NO |  | e.g. customer.group_changed, price.changed, credit.write_off. |
| `auditable_type` | VARCHAR(60) | YES |  | Morph alias of the affected record. |
| `auditable_id` | BIGINT UNSIGNED | YES |  |  |
| `old_values` | JSON | YES |  | Changed fields before the action. |
| `new_values` | JSON | YES |  | Changed fields after the action. |
| `reason` | VARCHAR(500) | YES |  | Reason entered by the user, where required. |
| `ip_address` | VARCHAR(45) | YES |  |  |
| `user_agent` | VARCHAR(500) | YES |  |  |
| `request_id` | VARCHAR(64) | YES |  | Correlates rows written by one request. |
| `created_at` | DATETIME | NO |  | Row creation time. |

### idempotency_keys

Results of idempotent write requests (place order, POS checkout, record payment). Purged after expiry.

- **Owner module:** Shared
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `scope` | VARCHAR(50) | NO |  | Operation name, e.g. sales.place_order. |
| `key` | VARCHAR(64) | NO |  | Client-generated key. |
| `request_hash` | CHAR(64) | NO |  | Hash of the request body; a different body with the same key is rejected. |
| `status` | VARCHAR(20) | NO | `PROCESSING` | PROCESSING, COMPLETED. |
| `result_type` | VARCHAR(40) | YES |  | e.g. ORDER. |
| `result_id` | BIGINT UNSIGNED | YES |  | Record to return on a repeated request. |
| `expires_at` | DATETIME | NO |  |  |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### document_sequences

Counters for human-readable document codes, per document type and period.

- **Owner module:** Shared
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `doc_type` | VARCHAR(30) | NO |  | ORDER_ONLINE, ORDER_POS, PAYMENT, GOODS_RECEIPT... |
| `period` | VARCHAR(10) | NO |  | e.g. 261128 (daily) or empty for a global counter. |
| `last_number` | INT UNSIGNED | NO | `0` | Last number issued. |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### daily_sales_summaries

Rebuildable projection for dashboards and period reports. Never a source of truth.

- **Owner module:** Report
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `business_date` | DATE | NO |  |  |
| `channel` | VARCHAR(20) | NO |  | ONLINE, POS. |
| `orders_count` | INT UNSIGNED | NO | `0` | Orders completed. |
| `gross_sales` | DECIMAL(15,2) | NO | `0.00` | Sum of items_subtotal. |
| `discount_total` | DECIMAL(15,2) | NO | `0.00` |  |
| `net_revenue` | DECIMAL(15,2) | NO | `0.00` | Before returns. |
| `shipping_income` | DECIMAL(15,2) | NO | `0.00` |  |
| `returns_amount` | DECIMAL(15,2) | NO | `0.00` | Revenue reversed by returns dated this day. |
| `cogs` | DECIMAL(15,2) | NO | `0.00` | Net of cost reversed by returns. |
| `gross_profit` | DECIMAL(15,2) | NO | `0.00` | net_revenue - returns_amount - cogs. |
| `collected_from_sales` | DECIMAL(15,2) | NO | `0.00` | Order payments received. |
| `collected_from_debt` | DECIMAL(15,2) | NO | `0.00` | Debt repayments received. |
| `refunds_paid` | DECIMAL(15,2) | NO | `0.00` | Refund payments made. |
| `new_debt` | DECIMAL(15,2) | NO | `0.00` | Debt posted. |
| `rebuilt_at` | DATETIME | NO |  |  |

### daily_product_sales_summaries

Rebuildable projection of sales per selling unit and day.

- **Owner module:** Report
- **Deletion:** Hard delete allowed
- **Primary key:** `id`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `business_date` | DATE | NO |  |  |
| `channel` | VARCHAR(20) | NO |  | ONLINE, POS. |
| `product_id` | BIGINT UNSIGNED | NO |  | FK → `products.id`. |
| `product_variant_id` | BIGINT UNSIGNED | NO |  | FK → `product_variants.id`. |
| `product_variant_unit_id` | BIGINT UNSIGNED | NO |  | FK → `product_variant_units.id`. |
| `quantity` | INT | NO | `0` | Units sold, net of returns, in the selling unit. |
| `basis_quantity` | BIGINT | NO | `0` | quantity x factor, so units of one variant can be added up. |
| `net_revenue` | DECIMAL(15,2) | NO | `0.00` | Net of returns. |
| `cogs` | DECIMAL(15,2) | NO | `0.00` | Net of cost reversed by returns. |
| `gross_profit` | DECIMAL(15,2) | NO | `0.00` | net_revenue - cogs. |
| `rebuilt_at` | DATETIME | NO |  |  |

---

## 8. Project Improvement Additive Tables (Batches 3–5)

Added across Project Improvement Batches 3–5 (migrations `2026_12_12_000910` through `2026_12_12_000930`). All existing tables and order/payment/inventory snapshots remain unchanged; `product_variants` also received an additive unique index `uq_product_variants_id_product_id (id, product_id)` to support composite FK integrity on `product_discounts`.

### product_relations

Directional related-product recommendations configured by Admin (`A → B` does not imply `B → A`).

- **Owner module:** Product
- **Deletion:** Hard delete allowed (`ON DELETE CASCADE` on both product FKs)
- **Primary key:** `id`
- **Unique constraints:** `uq_product_relations_pair (product_id, related_product_id)`
- **Check constraints:** `chk_product_relations_no_self (product_id <> related_product_id)`
- **Indexes:** `idx_product_relations_product_sort (product_id, sort_order, id)`, `idx_product_relations_related_id (related_product_id)`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `product_id` | BIGINT UNSIGNED | NO |  | Source product displaying recommendations. FK → `products.id` (`ON DELETE CASCADE`). |
| `related_product_id` | BIGINT UNSIGNED | NO |  | Recommended target product. FK → `products.id` (`ON DELETE CASCADE`). |
| `sort_order` | INT | NO | `0` | Display order configured by Admin (ascending). |
| `created_at` | DATETIME | NO |  | Row creation time. |

### product_discounts

Product-wide or selling-unit-specific percentage/fixed discounts resolved against the customer's active selling price from `PriceResolver`.

- **Owner module:** Promotion
- **Deletion:** Hard delete allowed (`ON DELETE RESTRICT` on product/variant/unit FKs; `ON DELETE SET NULL` on admin FKs)
- **Primary key:** `id`
- **Composite FKs:**
  - `fk_product_discounts_variant_product (product_variant_id, product_id)` → `product_variants(id, product_id)` (`ON DELETE RESTRICT`)
  - `fk_product_discounts_unit_variant (product_variant_unit_id, product_variant_id)` → `product_variant_units(id, product_variant_id)` (`ON DELETE RESTRICT`)
- **Check constraints:**
  - `chk_product_discounts_type`: `discount_type IN ('PERCENT', 'FIXED')`
  - `chk_product_discounts_value_pos`: `discount_value > 0`
  - `chk_product_discounts_percent_max`: `discount_type <> 'PERCENT' OR discount_value <= 100`
  - `chk_product_discounts_dates`: `starts_at IS NULL OR ends_at IS NULL OR ends_at > starts_at`
  - `chk_product_discounts_unit_pair`: `(product_variant_id IS NULL AND product_variant_unit_id IS NULL) OR (product_variant_id IS NOT NULL AND product_variant_unit_id IS NOT NULL)`
- **Indexes:** `idx_product_discounts_lookup (product_id, is_active, starts_at, ends_at)`, `idx_product_discounts_unit_lookup (product_variant_unit_id, is_active, starts_at, ends_at)`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `product_id` | BIGINT UNSIGNED | NO |  | Target product. FK → `products.id` (`ON DELETE RESTRICT`). |
| `product_variant_id` | BIGINT UNSIGNED | YES |  | NULL for product-wide discount; required when `product_variant_unit_id` is set. Part of composite FK to `product_variants`. |
| `product_variant_unit_id` | BIGINT UNSIGNED | YES |  | NULL for product-wide discount; specific selling unit when unit-scoped (overrides product-wide). Part of composite FK to `product_variant_units`. |
| `discount_type` | VARCHAR(16) | NO |  | `PERCENT` or `FIXED`. |
| `discount_value` | DECIMAL(15,2) | NO |  | Positive discount percentage (`<= 100`) or fixed VND reduction per unit. |
| `starts_at` | DATETIME | YES |  | Optional start timestamp (UTC). |
| `ends_at` | DATETIME | YES |  | Optional expiration timestamp (UTC); drives storefront countdown only when set. |
| `is_active` | TINYINT(1) | NO | `1` | 1 = eligible when within active time window. |
| `created_by_admin_id` | BIGINT UNSIGNED | YES |  | Admin who created the discount. FK → `admins.id` (`ON DELETE SET NULL`). |
| `updated_by_admin_id` | BIGINT UNSIGNED | YES |  | Admin who last modified the discount. FK → `admins.id` (`ON DELETE SET NULL`). |
| `created_at` | DATETIME | NO |  | Row creation time. |
| `updated_at` | DATETIME | NO |  | Last modification time. |

### wishlists

Saved favorite products for authenticated customers (guest favorites use session storage and merge into this table on login/registration).

- **Owner module:** Customer
- **Deletion:** Hard delete allowed (`ON DELETE CASCADE` on `customer_id` and `product_id`)
- **Primary key:** `id`
- **Unique constraints:** `uq_wishlists_customer_product (customer_id, product_id)`
- **Indexes:** `idx_wishlists_customer_created (customer_id, created_at, id)`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | NO | auto | Primary key, auto-increment. |
| `customer_id` | BIGINT UNSIGNED | NO |  | Owning customer. FK → `customers.id` (`ON DELETE CASCADE`). |
| `product_id` | BIGINT UNSIGNED | NO |  | Saved favorite product. FK → `products.id` (`ON DELETE CASCADE`). |
| `created_at` | DATETIME | NO |  | Timestamp when the product was added to favorites. |

### category_attributes

Category-scoped attribute assignments controlling which attributes appear for variant generation on products and sidebar filtering on storefront category pages (with ancestor inheritance).

- **Owner module:** Product
- **Deletion:** Hard delete allowed (`ON DELETE CASCADE` on `category_id` and `attribute_id`)
- **Primary key:** `category_id`, `attribute_id` (`pk_category_attributes`)
- **Indexes:** `idx_category_attributes_attribute_id (attribute_id)`

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `category_id` | BIGINT UNSIGNED | NO |  | Target category. FK → `categories.id` (`ON DELETE CASCADE`). |
| `attribute_id` | BIGINT UNSIGNED | NO |  | Allowed attribute for this category (and inheriting child categories). FK → `attributes.id` (`ON DELETE CASCADE`). |
| `sort_order` | INT | NO | `0` | Display order within the category. |
| `created_at` | DATETIME | NO |  | Row creation time. |


