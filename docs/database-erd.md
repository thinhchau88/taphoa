# Database ERD

Generated from the Phase 2 schema specification. The schema is too large for one readable diagram, so it is split into seven diagrams. Together they contain all 82 business tables.

**How to read**

- Each entity shows its primary key, foreign keys, unique business keys and the most important attributes. The complete column list is in [data-dictionary.md](data-dictionary.md).
- `||--o{` one-to-many, mandatory parent. `|o--o{` one-to-many, optional parent (nullable foreign key). `||--o|` one-to-zero-or-one.
- The label on a relationship is the foreign key column on the child side.
- An entity drawn without attributes belongs to another diagram and appears only as the target of a relationship.
- Polymorphic references (`source_type`/`source_id`, `auditable_*`, `notifiable_*`, `target_*`) have no foreign key and are not drawn.

## 1. Authentication and RBAC

```mermaid
erDiagram
    admins {
        bigint id PK
        varchar email UK
        varchar phone UK
        tinyint is_super_admin
        varchar status
    }
    roles {
        bigint id PK
        varchar code UK
    }
    permissions {
        bigint id PK
        varchar code UK
        varchar module
    }
    role_permissions {
        bigint role_id PK, FK
        bigint permission_id PK, FK
    }
    admin_roles {
        bigint admin_id PK, FK
        bigint role_id PK, FK
    }
    admin_password_reset_tokens {
        varchar email PK
    }
    customer_password_reset_tokens {
        varchar email PK
    }
    auth_login_logs {
        bigint id PK
        varchar guard
        tinyint succeeded
    }
    roles ||--o{ role_permissions : "role_id"
    permissions ||--o{ role_permissions : "permission_id"
    admins ||--o{ admin_roles : "admin_id"
    roles ||--o{ admin_roles : "role_id"
```

## 2. Customer and Pricing

```mermaid
erDiagram
    customer_groups {
        bigint id PK
        varchar code UK
        bigint default_price_list_id FK
        tinyint registration_default_key UK
    }
    customers {
        bigint id PK
        varchar code UK
        bigint customer_group_id FK
        bigint price_list_id FK
        varchar phone UK
        varchar email UK
        tinyint is_walk_in
        tinyint walk_in_key UK
        tinyint credit_enabled
        varchar status
        bigint created_by_admin_id FK
    }
    customer_addresses {
        bigint id PK
        bigint customer_id FK
    }
    customer_group_requests {
        bigint id PK
        bigint customer_id FK
        bigint current_group_id FK
        bigint requested_group_id FK
        varchar status
        bigint pending_key UK
        bigint reviewed_by_admin_id FK
    }
    customer_group_histories {
        bigint id PK
        bigint customer_id FK
        bigint from_group_id FK
        bigint to_group_id FK
        bigint customer_group_request_id FK
        bigint changed_by_admin_id FK
    }
    price_lists {
        bigint id PK
        varchar code UK
        tinyint is_base
        tinyint base_key UK
        tinyint is_active
        bigint created_by_admin_id FK
    }
    price_list_items {
        bigint id PK
        bigint price_list_id FK
        bigint product_variant_unit_id FK
        int min_quantity
        decimal price
        datetime starts_at
        datetime ends_at
        bigint created_by_admin_id FK
        bigint closed_by_admin_id FK
    }
    price_lists ||--o{ customer_groups : "default_price_list_id"
    customer_groups ||--o{ customers : "customer_group_id"
    price_lists |o--o{ customers : "price_list_id"
    admins |o--o{ customers : "created_by_admin_id"
    customers ||--o{ customer_addresses : "customer_id"
    customers ||--o{ customer_group_requests : "customer_id"
    customer_groups ||--o{ customer_group_requests : "current_group_id"
    customer_groups ||--o{ customer_group_requests : "requested_group_id"
    admins |o--o{ customer_group_requests : "reviewed_by_admin_id"
    customers ||--o{ customer_group_histories : "customer_id"
    customer_groups |o--o{ customer_group_histories : "from_group_id"
    customer_groups ||--o{ customer_group_histories : "to_group_id"
    customer_group_requests |o--o{ customer_group_histories : "customer_group_request_id"
    admins |o--o{ customer_group_histories : "changed_by_admin_id"
    admins |o--o{ price_lists : "created_by_admin_id"
    price_lists ||--o{ price_list_items : "price_list_id"
    product_variant_units ||--o{ price_list_items : "product_variant_unit_id"
    admins |o--o{ price_list_items : "created_by_admin_id"
    admins |o--o{ price_list_items : "closed_by_admin_id"
```

Referenced from other diagrams: `admins`, `product_variant_units`.

## 3. Product Catalog

```mermaid
erDiagram
    categories {
        bigint id PK
        bigint parent_id FK
        varchar slug UK
        tinyint is_active
        tinyint is_featured
    }
    brands {
        bigint id PK
        varchar slug UK
    }
    units {
        bigint id PK
        varchar code UK
        varchar name
    }
    products {
        bigint id PK
        bigint category_id FK
        bigint brand_id FK
        varchar name
        varchar slug UK
        varchar status
        bigint created_by_admin_id FK
    }
    product_images {
        bigint id PK
        bigint product_id FK
        bigint product_variant_id FK
    }
    attributes {
        bigint id PK
        varchar code UK
    }
    attribute_values {
        bigint id PK
        bigint attribute_id FK
        varchar value
    }
    product_attributes {
        bigint id PK
        bigint product_id FK
        bigint attribute_id FK
    }
    product_attribute_values {
        bigint id PK
        bigint product_id FK
        bigint attribute_id FK
        bigint attribute_value_id FK
    }
    product_variants {
        bigint id PK
        bigint product_id FK
        varchar sku UK
        varchar status
    }
    product_variant_attribute_values {
        bigint product_variant_id PK, FK
        bigint attribute_id PK, FK
        bigint attribute_value_id FK
    }
    product_variant_units {
        bigint id PK
        bigint product_variant_id FK
        bigint unit_id FK
        int conversion_factor
        tinyint is_basis
        bigint basis_key UK
        varchar sku UK
        tinyint is_active
    }
    product_barcodes {
        bigint id PK
        bigint product_variant_unit_id FK
        varchar barcode UK
    }
    categories |o--o{ categories : "parent_id"
    categories ||--o{ products : "category_id"
    brands |o--o{ products : "brand_id"
    admins |o--o{ products : "created_by_admin_id"
    products ||--o{ product_images : "product_id"
    product_variants |o--o{ product_images : "product_variant_id"
    attributes ||--o{ attribute_values : "attribute_id"
    products ||--o{ product_attributes : "product_id"
    attributes ||--o{ product_attributes : "attribute_id"
    products ||--o{ product_attribute_values : "product_id"
    attributes ||--o{ product_attribute_values : "attribute_id"
    attribute_values |o--o{ product_attribute_values : "attribute_value_id"
    products ||--o{ product_variants : "product_id"
    product_variants ||--o{ product_variant_attribute_values : "product_variant_id"
    attributes ||--o{ product_variant_attribute_values : "attribute_id"
    attribute_values ||--o{ product_variant_attribute_values : "attribute_value_id"
    product_variants ||--o{ product_variant_units : "product_variant_id"
    units ||--o{ product_variant_units : "unit_id"
    product_variant_units ||--o{ product_barcodes : "product_variant_unit_id"
```

Referenced from other diagrams: `admins`.

## 4. Inventory and Purchasing

```mermaid
erDiagram
    warehouses {
        bigint id PK
        varchar code UK
    }
    suppliers {
        bigint id PK
        varchar code UK
        varchar name
    }
    purchase_orders {
        bigint id PK
        varchar code UK
        bigint supplier_id FK
        bigint warehouse_id FK
        varchar status
        decimal total_amount
        bigint created_by_admin_id FK
    }
    purchase_order_items {
        bigint id PK
        bigint purchase_order_id FK
        bigint product_variant_id FK
        bigint product_variant_unit_id FK
        int quantity
        int received_basis_quantity
        decimal unit_cost
    }
    goods_receipts {
        bigint id PK
        varchar code UK
        varchar type
        bigint supplier_id FK
        bigint purchase_order_id FK
        bigint warehouse_id FK
        varchar status
        decimal total_amount
        bigint created_by_admin_id FK
        bigint posted_by_admin_id FK
    }
    goods_receipt_items {
        bigint id PK
        bigint goods_receipt_id FK
        bigint purchase_order_item_id FK
        bigint product_variant_id FK
        bigint product_variant_unit_id FK
        int quantity
        decimal unit_cost
        decimal line_total
        bigint inventory_batch_id FK
        bigint inventory_batch_balance_id FK
    }
    inventory_batches {
        bigint id PK
        bigint warehouse_id FK
        bigint product_variant_id FK
        varchar batch_code
        date expires_on
        varchar status
        datetime received_at
    }
    inventory_batch_balances {
        bigint id PK
        bigint warehouse_id FK
        bigint inventory_batch_id FK
        bigint product_variant_id FK
        bigint product_variant_unit_id FK
        int on_hand_quantity
        int reserved_quantity
        decimal total_cost
    }
    inventory_stocks {
        bigint id PK
        bigint warehouse_id FK
        bigint product_variant_id FK
        bigint product_variant_unit_id FK
        int on_hand_quantity
        int reserved_quantity
        int available_quantity
        decimal total_cost
    }
    inventory_transactions {
        bigint id PK
        bigint warehouse_id FK
        bigint product_variant_id FK
        bigint inventory_batch_id FK
        bigint inventory_batch_balance_id FK
        bigint product_variant_unit_id FK
        varchar type
        int on_hand_change
        int reserved_change
        bigint basis_quantity_change
        decimal cost_change
        varchar source_type
    }
    inventory_reservations {
        bigint id PK
        bigint order_id FK
        bigint order_item_id FK
        bigint product_variant_id FK
        bigint product_variant_unit_id FK
        bigint inventory_batch_id FK
        bigint inventory_batch_balance_id FK
        int quantity
        varchar status
    }
    order_item_allocations {
        bigint id PK
        bigint order_id FK
        bigint order_item_id FK
        bigint product_variant_id FK
        bigint product_variant_unit_id FK
        bigint inventory_batch_id FK
        bigint inventory_batch_balance_id FK
        int quantity
        decimal cost_amount
        decimal unit_cost
    }
    stock_adjustments {
        bigint id PK
        varchar code UK
        bigint warehouse_id FK
        varchar type
        varchar status
        bigint created_by_admin_id FK
        bigint posted_by_admin_id FK
    }
    stock_adjustment_items {
        bigint id PK
        bigint stock_adjustment_id FK
        bigint product_variant_id FK
        bigint product_variant_unit_id FK
        bigint inventory_batch_id FK
        bigint inventory_batch_balance_id FK
        int quantity_change
        decimal cost_impact
    }
    stock_conversions {
        bigint id PK
        varchar code UK
        bigint warehouse_id FK
        bigint order_id FK
        bigint reverses_conversion_id FK, UK
        varchar idempotency_key UK
        decimal total_cost_moved
        bigint created_by_admin_id FK
        datetime converted_at
    }
    stock_conversion_items {
        bigint id PK
        bigint stock_conversion_id FK
        bigint product_variant_id FK
        bigint inventory_batch_id FK
        bigint source_variant_unit_id FK
        int source_quantity
        bigint target_variant_unit_id FK
        int target_quantity
        bigint basis_quantity
        decimal cost_amount
        bigint source_balance_id FK
        bigint target_balance_id FK
    }
    product_cost_histories {
        bigint id PK
        bigint product_variant_id FK
        bigint product_variant_unit_id FK
        decimal unit_cost
        bigint inventory_batch_id FK
        datetime effective_at
        bigint created_by_admin_id FK
    }
    suppliers ||--o{ purchase_orders : "supplier_id"
    warehouses ||--o{ purchase_orders : "warehouse_id"
    admins ||--o{ purchase_orders : "created_by_admin_id"
    purchase_orders ||--o{ purchase_order_items : "purchase_order_id"
    product_variants ||--o{ purchase_order_items : "product_variant_id"
    product_variant_units ||--o{ purchase_order_items : "product_variant_unit_id"
    suppliers |o--o{ goods_receipts : "supplier_id"
    purchase_orders |o--o{ goods_receipts : "purchase_order_id"
    warehouses ||--o{ goods_receipts : "warehouse_id"
    admins ||--o{ goods_receipts : "created_by_admin_id"
    admins |o--o{ goods_receipts : "posted_by_admin_id"
    goods_receipts ||--o{ goods_receipt_items : "goods_receipt_id"
    purchase_order_items |o--o{ goods_receipt_items : "purchase_order_item_id"
    product_variants ||--o{ goods_receipt_items : "product_variant_id"
    product_variant_units ||--o{ goods_receipt_items : "product_variant_unit_id"
    inventory_batches |o--o{ goods_receipt_items : "inventory_batch_id"
    inventory_batch_balances |o--o{ goods_receipt_items : "inventory_batch_balance_id"
    warehouses ||--o{ inventory_batches : "warehouse_id"
    product_variants ||--o{ inventory_batches : "product_variant_id"
    warehouses ||--o{ inventory_batch_balances : "warehouse_id"
    inventory_batches ||--o{ inventory_batch_balances : "inventory_batch_id"
    product_variants ||--o{ inventory_batch_balances : "product_variant_id"
    product_variant_units ||--o{ inventory_batch_balances : "product_variant_unit_id"
    warehouses ||--o{ inventory_stocks : "warehouse_id"
    product_variants ||--o{ inventory_stocks : "product_variant_id"
    product_variant_units ||--o{ inventory_stocks : "product_variant_unit_id"
    warehouses ||--o{ inventory_transactions : "warehouse_id"
    product_variants ||--o{ inventory_transactions : "product_variant_id"
    inventory_batches ||--o{ inventory_transactions : "inventory_batch_id"
    inventory_batch_balances ||--o{ inventory_transactions : "inventory_batch_balance_id"
    product_variant_units ||--o{ inventory_transactions : "product_variant_unit_id"
    orders ||--o{ inventory_reservations : "order_id"
    order_items ||--o{ inventory_reservations : "order_item_id"
    product_variants ||--o{ inventory_reservations : "product_variant_id"
    product_variant_units ||--o{ inventory_reservations : "product_variant_unit_id"
    inventory_batches ||--o{ inventory_reservations : "inventory_batch_id"
    inventory_batch_balances ||--o{ inventory_reservations : "inventory_batch_balance_id"
    orders ||--o{ order_item_allocations : "order_id"
    order_items ||--o{ order_item_allocations : "order_item_id"
    product_variants ||--o{ order_item_allocations : "product_variant_id"
    product_variant_units ||--o{ order_item_allocations : "product_variant_unit_id"
    inventory_batches ||--o{ order_item_allocations : "inventory_batch_id"
    inventory_batch_balances ||--o{ order_item_allocations : "inventory_batch_balance_id"
    warehouses ||--o{ stock_adjustments : "warehouse_id"
    admins ||--o{ stock_adjustments : "created_by_admin_id"
    admins |o--o{ stock_adjustments : "posted_by_admin_id"
    stock_adjustments ||--o{ stock_adjustment_items : "stock_adjustment_id"
    product_variants ||--o{ stock_adjustment_items : "product_variant_id"
    product_variant_units ||--o{ stock_adjustment_items : "product_variant_unit_id"
    inventory_batches |o--o{ stock_adjustment_items : "inventory_batch_id"
    inventory_batch_balances |o--o{ stock_adjustment_items : "inventory_batch_balance_id"
    warehouses ||--o{ stock_conversions : "warehouse_id"
    orders |o--o{ stock_conversions : "order_id"
    stock_conversions |o--o| stock_conversions : "reverses_conversion_id"
    admins ||--o{ stock_conversions : "created_by_admin_id"
    stock_conversions ||--o{ stock_conversion_items : "stock_conversion_id"
    product_variants ||--o{ stock_conversion_items : "product_variant_id"
    inventory_batches ||--o{ stock_conversion_items : "inventory_batch_id"
    product_variant_units ||--o{ stock_conversion_items : "source_variant_unit_id"
    product_variant_units ||--o{ stock_conversion_items : "target_variant_unit_id"
    inventory_batch_balances ||--o{ stock_conversion_items : "source_balance_id"
    inventory_batch_balances ||--o{ stock_conversion_items : "target_balance_id"
    product_variants ||--o{ product_cost_histories : "product_variant_id"
    product_variant_units ||--o{ product_cost_histories : "product_variant_unit_id"
    inventory_batches |o--o{ product_cost_histories : "inventory_batch_id"
    admins |o--o{ product_cost_histories : "created_by_admin_id"
```

Referenced from other diagrams: `admins`, `order_items`, `orders`, `product_variant_units`, `product_variants`.

## 5. Sales and Orders

```mermaid
erDiagram
    carts {
        bigint id PK
        bigint customer_id FK, UK
        varchar session_token UK
    }
    cart_items {
        bigint id PK
        bigint cart_id FK
        bigint product_variant_unit_id FK
        int quantity
    }
    pos_shifts {
        bigint id PK
        varchar code UK
        bigint cashier_admin_id FK
        varchar status
        bigint open_key UK
        bigint closed_by_admin_id FK
    }
    pos_cash_movements {
        bigint id PK
        bigint pos_shift_id FK
        varchar type
        decimal amount
        bigint created_by_admin_id FK
    }
    pos_held_bills {
        bigint id PK
        bigint cashier_admin_id FK
        bigint pos_shift_id FK
        bigint customer_id FK
        varchar status
    }
    orders {
        bigint id PK
        varchar code UK
        varchar channel
        bigint customer_id FK
        bigint customer_group_id FK
        bigint price_list_id FK
        varchar fulfillment_method
        varchar status
        varchar payment_status
        varchar inventory_status
        varchar debt_status
        decimal grand_total
        decimal paid_amount
        decimal cost_total
        bigint pos_shift_id FK
        bigint created_by_admin_id FK
        varchar idempotency_key UK
        datetime placed_at
        date revenue_date
    }
    order_items {
        bigint id PK
        bigint order_id FK
        bigint product_id FK
        bigint product_variant_id FK
        bigint product_variant_unit_id FK
        int quantity
        bigint price_list_id FK
        bigint price_list_item_id FK
        decimal unit_price
        decimal net_amount
        decimal cost_total
    }
    order_discounts {
        bigint id PK
        bigint order_id FK
        bigint order_item_id FK
        varchar source_type
        bigint promotion_id FK
        bigint coupon_id FK
        decimal amount
        bigint applied_by_admin_id FK
    }
    order_status_histories {
        bigint id PK
        bigint order_id FK
        varchar to_status
    }
    order_returns {
        bigint id PK
        varchar code UK
        bigint order_id FK
        varchar status
        decimal goods_amount
        bigint created_by_admin_id FK
        bigint completed_by_admin_id FK
        date return_date
    }
    order_return_items {
        bigint id PK
        bigint order_return_id FK
        bigint order_item_id FK
        int quantity
        varchar item_condition
    }
    customers |o--o| carts : "customer_id"
    carts ||--o{ cart_items : "cart_id"
    product_variant_units ||--o{ cart_items : "product_variant_unit_id"
    admins ||--o{ pos_shifts : "cashier_admin_id"
    admins |o--o{ pos_shifts : "closed_by_admin_id"
    pos_shifts ||--o{ pos_cash_movements : "pos_shift_id"
    admins ||--o{ pos_cash_movements : "created_by_admin_id"
    admins ||--o{ pos_held_bills : "cashier_admin_id"
    pos_shifts |o--o{ pos_held_bills : "pos_shift_id"
    customers |o--o{ pos_held_bills : "customer_id"
    customers ||--o{ orders : "customer_id"
    customer_groups ||--o{ orders : "customer_group_id"
    price_lists ||--o{ orders : "price_list_id"
    pos_shifts |o--o{ orders : "pos_shift_id"
    admins |o--o{ orders : "created_by_admin_id"
    orders ||--o{ order_items : "order_id"
    products ||--o{ order_items : "product_id"
    product_variants ||--o{ order_items : "product_variant_id"
    product_variant_units ||--o{ order_items : "product_variant_unit_id"
    price_lists ||--o{ order_items : "price_list_id"
    price_list_items |o--o{ order_items : "price_list_item_id"
    orders ||--o{ order_discounts : "order_id"
    order_items |o--o{ order_discounts : "order_item_id"
    promotions |o--o{ order_discounts : "promotion_id"
    coupons |o--o{ order_discounts : "coupon_id"
    admins |o--o{ order_discounts : "applied_by_admin_id"
    orders ||--o{ order_status_histories : "order_id"
    orders ||--o{ order_returns : "order_id"
    admins ||--o{ order_returns : "created_by_admin_id"
    admins |o--o{ order_returns : "completed_by_admin_id"
    order_returns ||--o{ order_return_items : "order_return_id"
    order_items ||--o{ order_return_items : "order_item_id"
```

Referenced from other diagrams: `admins`, `coupons`, `customer_groups`, `customers`, `price_list_items`, `price_lists`, `product_variant_units`, `product_variants`, `products`, `promotions`.

## 6. Payments and Credit

```mermaid
erDiagram
    payment_methods {
        bigint id PK
        varchar code UK
        varchar type
    }
    payments {
        bigint id PK
        varchar code UK
        varchar direction
        varchar purpose
        bigint customer_id FK
        bigint order_id FK
        bigint refund_id FK
        bigint original_payment_id FK
        bigint payment_method_id FK
        decimal amount
        varchar status
        bigint pos_shift_id FK
        bigint received_by_admin_id FK
        varchar idempotency_key UK
        date business_date
    }
    payment_gateway_transactions {
        bigint id PK
        bigint payment_id FK
        varchar gateway
        varchar merchant_ref UK
        decimal amount
        varchar status
    }
    payment_gateway_callbacks {
        bigint id PK
        varchar gateway
        tinyint signature_valid
        varchar status
    }
    refunds {
        bigint id PK
        varchar code UK
        bigint order_id FK
        bigint order_return_id FK
        bigint customer_id FK
        varchar reason_type
        decimal amount
        varchar status
        bigint created_by_admin_id FK
    }
    customer_credit_accounts {
        bigint id PK
        bigint customer_id FK, UK
        decimal balance
    }
    credit_transactions {
        bigint id PK
        varchar code UK
        bigint credit_account_id FK
        bigint customer_id FK
        varchar type
        decimal amount
        decimal balance_after
        bigint order_id FK
        bigint payment_id FK
        bigint order_return_id FK
        bigint reverses_transaction_id FK, UK
        bigint created_by_admin_id FK
        date business_date
    }
    customer_debts {
        bigint id PK
        bigint credit_account_id FK
        bigint customer_id FK
        varchar source_type
        bigint order_id FK, UK
        bigint opening_transaction_id FK
        decimal original_amount
        decimal settled_amount
        decimal outstanding_amount
        varchar status
    }
    credit_allocations {
        bigint id PK
        bigint credit_transaction_id FK
        bigint customer_debt_id FK
        decimal amount
    }
    customers ||--o{ payments : "customer_id"
    orders |o--o{ payments : "order_id"
    refunds |o--o{ payments : "refund_id"
    payments |o--o{ payments : "original_payment_id"
    payment_methods ||--o{ payments : "payment_method_id"
    pos_shifts |o--o{ payments : "pos_shift_id"
    admins |o--o{ payments : "received_by_admin_id"
    payments ||--o{ payment_gateway_transactions : "payment_id"
    orders ||--o{ refunds : "order_id"
    order_returns |o--o{ refunds : "order_return_id"
    customers ||--o{ refunds : "customer_id"
    admins |o--o{ refunds : "created_by_admin_id"
    customers ||--o| customer_credit_accounts : "customer_id"
    customer_credit_accounts ||--o{ credit_transactions : "credit_account_id"
    customers ||--o{ credit_transactions : "customer_id"
    orders |o--o{ credit_transactions : "order_id"
    payments |o--o{ credit_transactions : "payment_id"
    order_returns |o--o{ credit_transactions : "order_return_id"
    credit_transactions |o--o| credit_transactions : "reverses_transaction_id"
    admins |o--o{ credit_transactions : "created_by_admin_id"
    customer_credit_accounts ||--o{ customer_debts : "credit_account_id"
    customers ||--o{ customer_debts : "customer_id"
    orders |o--o| customer_debts : "order_id"
    credit_transactions ||--o{ customer_debts : "opening_transaction_id"
    credit_transactions ||--o{ credit_allocations : "credit_transaction_id"
    customer_debts ||--o{ credit_allocations : "customer_debt_id"
```

Referenced from other diagrams: `admins`, `customers`, `order_returns`, `orders`, `pos_shifts`.

## 7. Marketing and System

```mermaid
erDiagram
    promotions {
        bigint id PK
        varchar code UK
        varchar name
        varchar type
        varchar discount_type
        datetime starts_at
        datetime ends_at
        tinyint is_active
        bigint created_by_admin_id FK
    }
    coupons {
        bigint id PK
        bigint promotion_id FK
        varchar code UK
    }
    promotion_targets {
        bigint id PK
        bigint promotion_id FK
        varchar target_type
        bigint target_id
    }
    promotion_customer_groups {
        bigint promotion_id PK, FK
        bigint customer_group_id PK, FK
    }
    promotion_usages {
        bigint id PK
        bigint promotion_id FK
        bigint coupon_id FK
        bigint customer_id FK
        bigint order_id FK
        decimal discount_amount
        varchar status
    }
    sliders {
        bigint id PK
        varchar title
        tinyint is_active
    }
    banners {
        bigint id PK
        varchar position
        varchar title
        tinyint is_active
    }
    pages {
        bigint id PK
        varchar slug UK
        varchar title
        bigint updated_by_admin_id FK
    }
    notifications {
        char id PK
        varchar type
    }
    notification_templates {
        bigint id PK
        varchar event
        varchar channel
    }
    notification_logs {
        bigint id PK
        varchar event
        varchar channel
        varchar dedupe_key UK
        varchar status
    }
    settings {
        bigint id PK
        varchar group
        varchar key
        bigint updated_by_admin_id FK
    }
    audit_logs {
        bigint id PK
        varchar actor_type
        varchar module
        varchar action
    }
    idempotency_keys {
        bigint id PK
        varchar scope
        varchar key
    }
    document_sequences {
        bigint id PK
        varchar doc_type
        varchar period
    }
    daily_sales_summaries {
        bigint id PK
        date business_date
        varchar channel
        decimal net_revenue
        decimal gross_profit
    }
    daily_product_sales_summaries {
        bigint id PK
        date business_date
        varchar channel
        bigint product_id FK
        bigint product_variant_id FK
        bigint product_variant_unit_id FK
        int quantity
        decimal net_revenue
    }
    admins |o--o{ promotions : "created_by_admin_id"
    promotions ||--o{ coupons : "promotion_id"
    promotions ||--o{ promotion_targets : "promotion_id"
    promotions ||--o{ promotion_customer_groups : "promotion_id"
    customer_groups ||--o{ promotion_customer_groups : "customer_group_id"
    promotions ||--o{ promotion_usages : "promotion_id"
    coupons |o--o{ promotion_usages : "coupon_id"
    customers ||--o{ promotion_usages : "customer_id"
    orders ||--o{ promotion_usages : "order_id"
    admins |o--o{ pages : "updated_by_admin_id"
    admins |o--o{ settings : "updated_by_admin_id"
    products ||--o{ daily_product_sales_summaries : "product_id"
    product_variants ||--o{ daily_product_sales_summaries : "product_variant_id"
    product_variant_units ||--o{ daily_product_sales_summaries : "product_variant_unit_id"
```

Referenced from other diagrams: `admins`, `customer_groups`, `customers`, `orders`, `product_variant_units`, `product_variants`, `products`.

## 8. Project Improvement Additive Tables (Batches 3–5)

```mermaid
erDiagram
    product_relations {
        bigint id PK
        bigint product_id FK
        bigint related_product_id FK
        int sort_order
        datetime created_at
    }
    product_discounts {
        bigint id PK
        bigint product_id FK
        bigint product_variant_id FK
        bigint product_variant_unit_id FK
        varchar discount_type
        decimal discount_value
        datetime starts_at
        datetime ends_at
        tinyint is_active
        bigint created_by_admin_id FK
        bigint updated_by_admin_id FK
    }
    wishlists {
        bigint id PK
        bigint customer_id FK
        bigint product_id FK
        datetime created_at
    }
    category_attributes {
        bigint category_id PK, FK
        bigint attribute_id PK, FK
        int sort_order
        datetime created_at
    }
    products ||--o{ product_relations : "product_id"
    products ||--o{ product_relations : "related_product_id"
    products ||--o{ product_discounts : "product_id"
    product_variants |o--o{ product_discounts : "product_variant_id, product_id"
    product_variant_units |o--o{ product_discounts : "product_variant_unit_id, product_variant_id"
    admins |o--o{ product_discounts : "created_by_admin_id"
    admins |o--o{ product_discounts : "updated_by_admin_id"
    customers ||--o{ wishlists : "customer_id"
    products ||--o{ wishlists : "product_id"
    categories ||--o{ category_attributes : "category_id"
    attributes ||--o{ category_attributes : "attribute_id"
```

Referenced from other diagrams: `admins`, `attributes`, `categories`, `customers`, `product_variant_units`, `product_variants`, `products`.


