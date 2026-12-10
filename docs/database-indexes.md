# Database Keys, Constraints and Indexes

Generated from the Phase 2 schema specification. For every table: primary key, unique constraints, secondary indexes with the query they serve, foreign keys with delete behaviour, and check constraints.

## Conventions

- **Names:** `uq_<table>_<columns>`, `idx_<table>_<columns>`, `fk_<table>_<column>`, `chk_<table>_<n>`, `ft_<table>_<columns>`. When a name would exceed MySQL's 64-character limit, column names are abbreviated to their initials.
- **Foreign keys are always indexed.** InnoDB needs an index on every foreign key column. Where a listed unique constraint or index already starts with that column, it serves the foreign key; otherwise a single-column index `idx_<table>_<column>` is created. These implicit indexes are not repeated below.
- **Delete behaviour:** `RESTRICT` by default, so history cannot be orphaned. `CASCADE` only for owned child rows of data that may be hard-deleted (pivots, cart lines, addresses, images). `SET NULL` only for optional "created by" references on master data.
- **Update behaviour:** primary keys never change; `ON UPDATE RESTRICT` everywhere.
- **Uniqueness and soft deletes:** unique constraints do not include `deleted_at`. A soft-deleted row keeps its code/SKU/slug reserved, which is intended (codes are never reused). See database-design.md §5.
- **Conditional uniqueness** ("only one row where …") uses a stored generated column that is NULL when the condition is false, with a unique index on it; MySQL allows many NULLs in a unique index.
- **Check constraints** are enforced by MySQL 8.0.16+ and are a last line of defence behind the services.
- **Left-prefix rule:** composite indexes are ordered equality columns first, then the range/sort column, so one index serves several queries.

## Hot paths and the indexes that serve them

| Operation | Query shape | Index |
|---|---|---|
| POS barcode scan | `product_barcodes WHERE barcode = ?` | `uq_product_barcodes_barcode` |
| Price resolution | `price_list_items WHERE product_variant_unit_id = ? AND price_list_id IN (?, base) AND starts_at <= now AND (ends_at IS NULL OR ends_at > now)` | `idx_price_list_items_product_variant_unit_id_price_list_id_min_quantity_starts_at` (abbreviated name) |
| FEFO allocation (per unit) | `inventory_batch_balances JOIN inventory_batches WHERE product_variant_unit_id = ? AND on_hand_quantity > reserved_quantity AND batch status = 'ACTIVE' ORDER BY expires_on, received_at, id FOR UPDATE` | Unit index on `inventory_batch_balances` + FEFO index on `inventory_batches` |
| Stock state per unit on catalogue and POS | `inventory_stocks WHERE product_variant_unit_id IN (…)` | `uq_inventory_stocks_warehouse_id_product_variant_unit_id` |
| Conversion screen | `inventory_batch_balances WHERE product_variant_id = ?` | `idx_inventory_batch_balances_product_variant_id_warehouse_id` |
| Category listing | `products WHERE category_id IN (…) AND status = 'ACTIVE'` | `idx_products_category_id_status` |
| Customer order history | `orders WHERE customer_id = ? ORDER BY placed_at DESC` | `idx_orders_customer_id_placed_at` |
| Admin order search by date | `orders WHERE placed_at BETWEEN ? AND ?` (+ status) | `idx_orders_placed_at`, `idx_orders_status_placed_at` |
| Revenue report | `orders WHERE revenue_date BETWEEN ? AND ?` | `idx_orders_revenue_date_channel` |
| Repayment allocation | `customer_debts WHERE customer_id = ? AND status = 'OPEN' ORDER BY opened_at FOR UPDATE` | `idx_customer_debts_customer_id_status_opened_at` |
| Gateway callback | `payment_gateway_transactions WHERE merchant_ref = ?` | `uq_payment_gateway_transactions_merchant_ref` |
| Idempotent retry | `idempotency_keys WHERE scope = ? AND key = ?` | `uq_idempotency_keys_scope_key` |

---

## 1. Authentication and RBAC

### admins

- **Primary key:** (`id`)
- **Unique:**
  - `uq_admins_email` (`email`)
  - `uq_admins_phone` (`phone`)
- **Indexes:**
  - `idx_admins_status` (`status`) — List active staff.

### roles

- **Primary key:** (`id`)
- **Unique:**
  - `uq_roles_code` (`code`)

### permissions

- **Primary key:** (`id`)
- **Unique:**
  - `uq_permissions_code` (`code`)
- **Indexes:**
  - `idx_permissions_module` (`module`) — Group permissions by module.

### role_permissions

- **Primary key:** (`role_id`, `permission_id`)
- **Indexes:**
  - `idx_role_permissions_permission_id` (`permission_id`) — Reverse lookup.
- **Foreign keys:**
  - `fk_role_permissions_role_id`: `role_id` → `roles.id`, ON DELETE CASCADE
  - `fk_role_permissions_permission_id`: `permission_id` → `permissions.id`, ON DELETE CASCADE

### admin_roles

- **Primary key:** (`admin_id`, `role_id`)
- **Indexes:**
  - `idx_admin_roles_role_id` (`role_id`) — Reverse lookup.
- **Foreign keys:**
  - `fk_admin_roles_admin_id`: `admin_id` → `admins.id`, ON DELETE CASCADE
  - `fk_admin_roles_role_id`: `role_id` → `roles.id`, ON DELETE CASCADE

### admin_password_reset_tokens

- **Primary key:** (`email`)

### customer_password_reset_tokens

- **Primary key:** (`email`)

### auth_login_logs

- **Primary key:** (`id`)
- **Indexes:**
  - `idx_auth_login_logs_guard_user_id_created_at` (`guard`, `user_id`, `created_at`) — Login history of one account.
  - `idx_auth_login_logs_identifier_created_at` (`identifier`, `created_at`) — Attempts against one identifier.
  - `idx_auth_login_logs_ip_address_created_at` (`ip_address`, `created_at`) — Attempts from one address.

---

## 2. Customer and Pricing

### customer_groups

- **Primary key:** (`id`)
- **Unique:**
  - `uq_customer_groups_code` (`code`)
  - `uq_customer_groups_registration_default_key` (`registration_default_key`)
- **Foreign keys:**
  - `fk_customer_groups_default_price_list_id`: `default_price_list_id` → `price_lists.id`, ON DELETE RESTRICT

### customers

- **Primary key:** (`id`)
- **Unique:**
  - `uq_customers_code` (`code`)
  - `uq_customers_phone` (`phone`)
  - `uq_customers_email` (`email`)
  - `uq_customers_walk_in_key` (`walk_in_key`)
- **Indexes:**
  - `idx_customers_customer_group_id_status` (`customer_group_id`, `status`) — Filter customers by group.
  - `idx_customers_search_name` (`search_name`) — Search by name (prefix).
  - `idx_customers_credit_enabled` (`credit_enabled`) — List credit customers.
- **Foreign keys:**
  - `fk_customers_customer_group_id`: `customer_group_id` → `customer_groups.id`, ON DELETE RESTRICT
  - `fk_customers_price_list_id`: `price_list_id` → `price_lists.id`, ON DELETE RESTRICT
  - `fk_customers_created_by_admin_id`: `created_by_admin_id` → `admins.id`, ON DELETE SET NULL
- **Checks:**
  - `chk_customers_1`: `is_walk_in = 1 OR phone IS NOT NULL` — Every real customer has a phone number.

### customer_addresses

- **Primary key:** (`id`)
- **Indexes:**
  - `idx_customer_addresses_customer_id_is_default` (`customer_id`, `is_default`) — Load a customer's addresses, default first.
- **Foreign keys:**
  - `fk_customer_addresses_customer_id`: `customer_id` → `customers.id`, ON DELETE CASCADE

### customer_group_requests

- **Primary key:** (`id`)
- **Unique:**
  - `uq_customer_group_requests_pending_key` (`pending_key`)
- **Indexes:**
  - `idx_customer_group_requests_status_created_at` (`status`, `created_at`) — Admin queue of open requests.
  - `idx_customer_group_requests_customer_id_created_at` (`customer_id`, `created_at`) — Request history of a customer.
- **Foreign keys:**
  - `fk_customer_group_requests_customer_id`: `customer_id` → `customers.id`, ON DELETE RESTRICT
  - `fk_customer_group_requests_current_group_id`: `current_group_id` → `customer_groups.id`, ON DELETE RESTRICT
  - `fk_customer_group_requests_requested_group_id`: `requested_group_id` → `customer_groups.id`, ON DELETE RESTRICT
  - `fk_customer_group_requests_reviewed_by_admin_id`: `reviewed_by_admin_id` → `admins.id`, ON DELETE RESTRICT

### customer_group_histories

- **Primary key:** (`id`)
- **Indexes:**
  - `idx_customer_group_histories_customer_id_created_at` (`customer_id`, `created_at`) — Group history of a customer.
- **Foreign keys:**
  - `fk_customer_group_histories_customer_id`: `customer_id` → `customers.id`, ON DELETE RESTRICT
  - `fk_customer_group_histories_from_group_id`: `from_group_id` → `customer_groups.id`, ON DELETE RESTRICT
  - `fk_customer_group_histories_to_group_id`: `to_group_id` → `customer_groups.id`, ON DELETE RESTRICT
  - `fk_customer_group_histories_customer_group_request_id`: `customer_group_request_id` → `customer_group_requests.id`, ON DELETE RESTRICT
  - `fk_customer_group_histories_changed_by_admin_id`: `changed_by_admin_id` → `admins.id`, ON DELETE RESTRICT

### price_lists

- **Primary key:** (`id`)
- **Unique:**
  - `uq_price_lists_code` (`code`)
  - `uq_price_lists_base_key` (`base_key`)
- **Foreign keys:**
  - `fk_price_lists_created_by_admin_id`: `created_by_admin_id` → `admins.id`, ON DELETE SET NULL
- **Checks:**
  - `chk_price_lists_1`: `ends_at IS NULL OR starts_at IS NULL OR ends_at > starts_at` — Valid period.

### price_list_items

- **Primary key:** (`id`)
- **Unique:**
  - `uq_price_list_items_pli_pvui_mq_sa` (`price_list_id`, `product_variant_unit_id`, `min_quantity`, `starts_at`)
- **Indexes:**
  - `idx_price_list_items_pvui_pli_mq_sa` (`product_variant_unit_id`, `price_list_id`, `min_quantity`, `starts_at`) — Price resolution: all tiers of one unit in one or two lists.
  - `idx_price_list_items_price_list_id_ends_at` (`price_list_id`, `ends_at`) — List current prices of a price list.
- **Foreign keys:**
  - `fk_price_list_items_price_list_id`: `price_list_id` → `price_lists.id`, ON DELETE RESTRICT
  - `fk_price_list_items_product_variant_unit_id`: `product_variant_unit_id` → `product_variant_units.id`, ON DELETE RESTRICT
  - `fk_price_list_items_created_by_admin_id`: `created_by_admin_id` → `admins.id`, ON DELETE SET NULL
  - `fk_price_list_items_closed_by_admin_id`: `closed_by_admin_id` → `admins.id`, ON DELETE SET NULL
- **Checks:**
  - `chk_price_list_items_1`: `price >= 0` — No negative prices.
  - `chk_price_list_items_2`: `min_quantity > 0` — Tier threshold is positive.
  - `chk_price_list_items_3`: `ends_at IS NULL OR ends_at > starts_at` — Valid period.

---

## 3. Product Catalog

### categories

- **Primary key:** (`id`)
- **Unique:**
  - `uq_categories_slug` (`slug`)
- **Indexes:**
  - `idx_categories_parent_id_sort_order` (`parent_id`, `sort_order`) — Build the tree and menus.
  - `idx_categories_is_featured_featured_sort_order` (`is_featured`, `featured_sort_order`) — Homepage featured categories.
  - `idx_categories_path` (`path`) — Descendant lookup by path prefix.
- **Foreign keys:**
  - `fk_categories_parent_id`: `parent_id` → `categories.id`, ON DELETE RESTRICT

### brands

- **Primary key:** (`id`)
- **Unique:**
  - `uq_brands_slug` (`slug`)

### units

- **Primary key:** (`id`)
- **Unique:**
  - `uq_units_code` (`code`)

### products

- **Primary key:** (`id`)
- **Unique:**
  - `uq_products_slug` (`slug`)
- **Indexes:**
  - `idx_products_category_id_status` (`category_id`, `status`) — Category listing.
  - `idx_products_brand_id_status` (`brand_id`, `status`) — Brand filter.
  - `idx_products_status_published_at` (`status`, `published_at`) — Newest products.
  - `ft_products_name_search_name` FULLTEXT (`name`, `search_name`) — Keyword search.
- **Foreign keys:**
  - `fk_products_category_id`: `category_id` → `categories.id`, ON DELETE RESTRICT
  - `fk_products_brand_id`: `brand_id` → `brands.id`, ON DELETE RESTRICT
  - `fk_products_created_by_admin_id`: `created_by_admin_id` → `admins.id`, ON DELETE SET NULL

### product_images

- **Primary key:** (`id`)
- **Indexes:**
  - `idx_product_images_product_id_sort_order` (`product_id`, `sort_order`) — Gallery order.
- **Foreign keys:**
  - `fk_product_images_product_id`: `product_id` → `products.id`, ON DELETE CASCADE
  - `fk_product_images_product_variant_id`: `product_variant_id` → `product_variants.id`, ON DELETE CASCADE

### attributes

- **Primary key:** (`id`)
- **Unique:**
  - `uq_attributes_code` (`code`)

### attribute_values

- **Primary key:** (`id`)
- **Unique:**
  - `uq_attribute_values_attribute_id_slug` (`attribute_id`, `slug`)
- **Foreign keys:**
  - `fk_attribute_values_attribute_id`: `attribute_id` → `attributes.id`, ON DELETE RESTRICT

### product_attributes

- **Primary key:** (`id`)
- **Unique:**
  - `uq_product_attributes_product_id_attribute_id` (`product_id`, `attribute_id`)
- **Foreign keys:**
  - `fk_product_attributes_product_id`: `product_id` → `products.id`, ON DELETE CASCADE
  - `fk_product_attributes_attribute_id`: `attribute_id` → `attributes.id`, ON DELETE RESTRICT

### product_attribute_values

- **Primary key:** (`id`)
- **Indexes:**
  - `idx_product_attribute_values_product_id_attribute_id` (`product_id`, `attribute_id`) — Load a product's specifications.
  - `idx_product_attribute_values_attribute_value_id_product_id` (`attribute_value_id`, `product_id`) — Storefront filter by attribute value.
- **Foreign keys:**
  - `fk_product_attribute_values_product_id`: `product_id` → `products.id`, ON DELETE CASCADE
  - `fk_product_attribute_values_attribute_id`: `attribute_id` → `attributes.id`, ON DELETE RESTRICT
  - `fk_product_attribute_values_attribute_value_id`: `attribute_value_id` → `attribute_values.id`, ON DELETE RESTRICT

### product_variants

- **Primary key:** (`id`)
- **Unique:**
  - `uq_product_variants_sku` (`sku`)
  - `uq_product_variants_product_id_option_signature` (`product_id`, `option_signature`)
- **Indexes:**
  - `idx_product_variants_product_id_status` (`product_id`, `status`) — Variants of a product.
- **Foreign keys:**
  - `fk_product_variants_product_id`: `product_id` → `products.id`, ON DELETE RESTRICT

### product_variant_attribute_values

- **Primary key:** (`product_variant_id`, `attribute_id`)
- **Indexes:**
  - `idx_product_variant_attribute_values_avi_pvi` (`attribute_value_id`, `product_variant_id`) — Storefront filter by variant option.
- **Foreign keys:**
  - `fk_product_variant_attribute_values_product_variant_id`: `product_variant_id` → `product_variants.id`, ON DELETE CASCADE
  - `fk_product_variant_attribute_values_attribute_id`: `attribute_id` → `attributes.id`, ON DELETE RESTRICT
  - `fk_product_variant_attribute_values_attribute_value_id`: `attribute_value_id` → `attribute_values.id`, ON DELETE RESTRICT

### product_variant_units

- **Primary key:** (`id`)
- **Unique:**
  - `uq_product_variant_units_basis_key` (`basis_key`)
  - `uq_product_variant_units_sku` (`sku`)
  - `uq_product_variant_units_product_variant_id_unit_id` (`product_variant_id`, `unit_id`)
  - `uq_product_variant_units_id_product_variant_id` (`id`, `product_variant_id`)
- **Foreign keys:**
  - `fk_product_variant_units_product_variant_id`: `product_variant_id` → `product_variants.id`, ON DELETE RESTRICT
  - `fk_product_variant_units_unit_id`: `unit_id` → `units.id`, ON DELETE RESTRICT
- **Checks:**
  - `chk_product_variant_units_1`: `conversion_factor >= 1` — Positive integer factor.
  - `chk_product_variant_units_2`: `is_basis = 0 OR conversion_factor = 1` — The reconciliation basis always has factor 1.

### product_barcodes

- **Primary key:** (`id`)
- **Unique:**
  - `uq_product_barcodes_barcode` (`barcode`)
- **Foreign keys:**
  - `fk_product_barcodes_product_variant_unit_id`: `product_variant_unit_id` → `product_variant_units.id`, ON DELETE CASCADE

---

## 4. Inventory and Purchasing

### warehouses

- **Primary key:** (`id`)
- **Unique:**
  - `uq_warehouses_code` (`code`)

### suppliers

- **Primary key:** (`id`)
- **Unique:**
  - `uq_suppliers_code` (`code`)
- **Indexes:**
  - `idx_suppliers_search_name` (`search_name`) — Search by name.
  - `idx_suppliers_phone` (`phone`) — Search by phone.

### purchase_orders

- **Primary key:** (`id`)
- **Unique:**
  - `uq_purchase_orders_code` (`code`)
- **Indexes:**
  - `idx_purchase_orders_supplier_id_order_date` (`supplier_id`, `order_date`) — Purchase history of a supplier.
  - `idx_purchase_orders_status_order_date` (`status`, `order_date`) — Open purchase orders.
- **Foreign keys:**
  - `fk_purchase_orders_supplier_id`: `supplier_id` → `suppliers.id`, ON DELETE RESTRICT
  - `fk_purchase_orders_warehouse_id`: `warehouse_id` → `warehouses.id`, ON DELETE RESTRICT
  - `fk_purchase_orders_created_by_admin_id`: `created_by_admin_id` → `admins.id`, ON DELETE RESTRICT

### purchase_order_items

- **Primary key:** (`id`)
- **Unique:**
  - `uq_purchase_order_items_poi_pvui` (`purchase_order_id`, `product_variant_unit_id`)
- **Foreign keys:**
  - `fk_purchase_order_items_purchase_order_id`: `purchase_order_id` → `purchase_orders.id`, ON DELETE RESTRICT
  - `fk_purchase_order_items_product_variant_id`: `product_variant_id` → `product_variants.id`, ON DELETE RESTRICT
  - `fk_purchase_order_items_product_variant_unit_id`: `product_variant_unit_id` → `product_variant_units.id`, ON DELETE RESTRICT
  - `fk_purchase_order_items_pvui_pvi`: (`product_variant_unit_id`, `product_variant_id`) → `product_variant_units` (`id`, `product_variant_id`), ON DELETE RESTRICT — guarantees the unit belongs to the variant on the same row
- **Checks:**
  - `chk_purchase_order_items_1`: `quantity > 0` — Positive quantity.

### goods_receipts

- **Primary key:** (`id`)
- **Unique:**
  - `uq_goods_receipts_code` (`code`)
- **Indexes:**
  - `idx_goods_receipts_supplier_id_received_at` (`supplier_id`, `received_at`) — Receipts of a supplier.
  - `idx_goods_receipts_status_received_at` (`status`, `received_at`) — Receipt list.
- **Foreign keys:**
  - `fk_goods_receipts_supplier_id`: `supplier_id` → `suppliers.id`, ON DELETE RESTRICT
  - `fk_goods_receipts_purchase_order_id`: `purchase_order_id` → `purchase_orders.id`, ON DELETE RESTRICT
  - `fk_goods_receipts_warehouse_id`: `warehouse_id` → `warehouses.id`, ON DELETE RESTRICT
  - `fk_goods_receipts_created_by_admin_id`: `created_by_admin_id` → `admins.id`, ON DELETE RESTRICT
  - `fk_goods_receipts_posted_by_admin_id`: `posted_by_admin_id` → `admins.id`, ON DELETE RESTRICT

### goods_receipt_items

- **Primary key:** (`id`)
- **Foreign keys:**
  - `fk_goods_receipt_items_goods_receipt_id`: `goods_receipt_id` → `goods_receipts.id`, ON DELETE RESTRICT
  - `fk_goods_receipt_items_purchase_order_item_id`: `purchase_order_item_id` → `purchase_order_items.id`, ON DELETE RESTRICT
  - `fk_goods_receipt_items_product_variant_id`: `product_variant_id` → `product_variants.id`, ON DELETE RESTRICT
  - `fk_goods_receipt_items_product_variant_unit_id`: `product_variant_unit_id` → `product_variant_units.id`, ON DELETE RESTRICT
  - `fk_goods_receipt_items_inventory_batch_id`: `inventory_batch_id` → `inventory_batches.id`, ON DELETE RESTRICT
  - `fk_goods_receipt_items_inventory_batch_balance_id`: `inventory_batch_balance_id` → `inventory_batch_balances.id`, ON DELETE RESTRICT
  - `fk_goods_receipt_items_pvui_pvi`: (`product_variant_unit_id`, `product_variant_id`) → `product_variant_units` (`id`, `product_variant_id`), ON DELETE RESTRICT — guarantees the unit belongs to the variant on the same row
- **Checks:**
  - `chk_goods_receipt_items_1`: `quantity > 0` — Positive quantity.
  - `chk_goods_receipt_items_2`: `unit_cost >= 0` — No negative cost.

### inventory_batches

- **Primary key:** (`id`)
- **Unique:**
  - `uq_inventory_batches_warehouse_id_product_variant_id_batch_code` (`warehouse_id`, `product_variant_id`, `batch_code`)
- **Indexes:**
  - `idx_inventory_batches_pvi_wi_s_eo_ra` (`product_variant_id`, `warehouse_id`, `status`, `expires_on`, `received_at`) — FEFO ordering of a variant's batches.
  - `idx_inventory_batches_expires_on_status` (`expires_on`, `status`) — Near-expiry and expired stock lists.
- **Foreign keys:**
  - `fk_inventory_batches_warehouse_id`: `warehouse_id` → `warehouses.id`, ON DELETE RESTRICT
  - `fk_inventory_batches_product_variant_id`: `product_variant_id` → `product_variants.id`, ON DELETE RESTRICT

### inventory_batch_balances

- **Primary key:** (`id`)
- **Unique:**
  - `uq_inventory_batch_balances_ibi_pvui` (`inventory_batch_id`, `product_variant_unit_id`)
- **Indexes:**
  - `idx_inventory_batch_balances_pvui_wi_ohq` (`product_variant_unit_id`, `warehouse_id`, `on_hand_quantity`) — Candidate balances of a unit for allocation.
  - `idx_inventory_batch_balances_product_variant_id_warehouse_id` (`product_variant_id`, `warehouse_id`) — All balances of a variant (conversion screen, reconciliation).
- **Foreign keys:**
  - `fk_inventory_batch_balances_warehouse_id`: `warehouse_id` → `warehouses.id`, ON DELETE RESTRICT
  - `fk_inventory_batch_balances_inventory_batch_id`: `inventory_batch_id` → `inventory_batches.id`, ON DELETE RESTRICT
  - `fk_inventory_batch_balances_product_variant_id`: `product_variant_id` → `product_variants.id`, ON DELETE RESTRICT
  - `fk_inventory_batch_balances_product_variant_unit_id`: `product_variant_unit_id` → `product_variant_units.id`, ON DELETE RESTRICT
  - `fk_inventory_batch_balances_pvui_pvi`: (`product_variant_unit_id`, `product_variant_id`) → `product_variant_units` (`id`, `product_variant_id`), ON DELETE RESTRICT — guarantees the unit belongs to the variant on the same row
- **Checks:**
  - `chk_inventory_batch_balances_1`: `reserved_quantity <= on_hand_quantity` — Cannot reserve more than is on hand.
  - `chk_inventory_batch_balances_2`: `total_cost >= 0` — No negative cost.
  - `chk_inventory_batch_balances_3`: `on_hand_quantity > 0 OR total_cost = 0` — An empty balance carries no cost.

### inventory_stocks

- **Primary key:** (`id`)
- **Unique:**
  - `uq_inventory_stocks_warehouse_id_product_variant_unit_id` (`warehouse_id`, `product_variant_unit_id`)
- **Indexes:**
  - `idx_inventory_stocks_product_variant_id_warehouse_id` (`product_variant_id`, `warehouse_id`) — All unit rows of a variant.
  - `idx_inventory_stocks_available_quantity` (`available_quantity`) — In-stock filter.
- **Foreign keys:**
  - `fk_inventory_stocks_warehouse_id`: `warehouse_id` → `warehouses.id`, ON DELETE RESTRICT
  - `fk_inventory_stocks_product_variant_id`: `product_variant_id` → `product_variants.id`, ON DELETE RESTRICT
  - `fk_inventory_stocks_product_variant_unit_id`: `product_variant_unit_id` → `product_variant_units.id`, ON DELETE RESTRICT
  - `fk_inventory_stocks_product_variant_unit_id_product_variant_id`: (`product_variant_unit_id`, `product_variant_id`) → `product_variant_units` (`id`, `product_variant_id`), ON DELETE RESTRICT — guarantees the unit belongs to the variant on the same row
- **Checks:**
  - `chk_inventory_stocks_1`: `reserved_quantity <= on_hand_quantity` — Consistent totals.

### inventory_transactions

- **Primary key:** (`id`)
- **Indexes:**
  - `idx_inventory_transactions_inventory_batch_balance_id_id` (`inventory_batch_balance_id`, `id`) — Balance history, reconciliation, "untouched since" check for conversion reversal.
  - `idx_inventory_transactions_inventory_batch_id_id` (`inventory_batch_id`, `id`) — Batch history across units.
  - `idx_inventory_transactions_product_variant_id_occurred_at` (`product_variant_id`, `occurred_at`) — Stock card of a variant.
  - `idx_inventory_transactions_product_variant_unit_id_occurred_at` (`product_variant_unit_id`, `occurred_at`) — Stock card of one unit.
  - `idx_inventory_transactions_source_type_source_id` (`source_type`, `source_id`) — Movements of a document.
  - `idx_inventory_transactions_type_occurred_at` (`type`, `occurred_at`) — Movement reports by type.
- **Foreign keys:**
  - `fk_inventory_transactions_warehouse_id`: `warehouse_id` → `warehouses.id`, ON DELETE RESTRICT
  - `fk_inventory_transactions_product_variant_id`: `product_variant_id` → `product_variants.id`, ON DELETE RESTRICT
  - `fk_inventory_transactions_inventory_batch_id`: `inventory_batch_id` → `inventory_batches.id`, ON DELETE RESTRICT
  - `fk_inventory_transactions_inventory_batch_balance_id`: `inventory_batch_balance_id` → `inventory_batch_balances.id`, ON DELETE RESTRICT
  - `fk_inventory_transactions_product_variant_unit_id`: `product_variant_unit_id` → `product_variant_units.id`, ON DELETE RESTRICT

### inventory_reservations

- **Primary key:** (`id`)
- **Unique:**
  - `uq_inventory_reservations_order_item_id_inventory_batch_id` (`order_item_id`, `inventory_batch_id`)
- **Indexes:**
  - `idx_inventory_reservations_order_id_status` (`order_id`, `status`) — Reservations of an order.
  - `idx_inventory_reservations_inventory_batch_balance_id_status` (`inventory_batch_balance_id`, `status`) — Reservations on a balance.
- **Foreign keys:**
  - `fk_inventory_reservations_order_id`: `order_id` → `orders.id`, ON DELETE RESTRICT
  - `fk_inventory_reservations_order_item_id`: `order_item_id` → `order_items.id`, ON DELETE RESTRICT
  - `fk_inventory_reservations_product_variant_id`: `product_variant_id` → `product_variants.id`, ON DELETE RESTRICT
  - `fk_inventory_reservations_product_variant_unit_id`: `product_variant_unit_id` → `product_variant_units.id`, ON DELETE RESTRICT
  - `fk_inventory_reservations_inventory_batch_id`: `inventory_batch_id` → `inventory_batches.id`, ON DELETE RESTRICT
  - `fk_inventory_reservations_inventory_batch_balance_id`: `inventory_batch_balance_id` → `inventory_batch_balances.id`, ON DELETE RESTRICT
- **Checks:**
  - `chk_inventory_reservations_1`: `quantity > 0` — Positive quantity.

### order_item_allocations

- **Primary key:** (`id`)
- **Unique:**
  - `uq_order_item_allocations_order_item_id_inventory_batch_id` (`order_item_id`, `inventory_batch_id`)
- **Indexes:**
  - `idx_order_item_allocations_order_id` (`order_id`) — Allocations of an order.
  - `idx_order_item_allocations_inventory_batch_id` (`inventory_batch_id`) — Sales of a batch (traceability/recall).
- **Foreign keys:**
  - `fk_order_item_allocations_order_id`: `order_id` → `orders.id`, ON DELETE RESTRICT
  - `fk_order_item_allocations_order_item_id`: `order_item_id` → `order_items.id`, ON DELETE RESTRICT
  - `fk_order_item_allocations_product_variant_id`: `product_variant_id` → `product_variants.id`, ON DELETE RESTRICT
  - `fk_order_item_allocations_product_variant_unit_id`: `product_variant_unit_id` → `product_variant_units.id`, ON DELETE RESTRICT
  - `fk_order_item_allocations_inventory_batch_id`: `inventory_batch_id` → `inventory_batches.id`, ON DELETE RESTRICT
  - `fk_order_item_allocations_inventory_batch_balance_id`: `inventory_batch_balance_id` → `inventory_batch_balances.id`, ON DELETE RESTRICT
- **Checks:**
  - `chk_order_item_allocations_1`: `quantity > 0 AND returned_quantity <= quantity` — Valid quantities.
  - `chk_order_item_allocations_2`: `returned_cost_amount >= 0 AND returned_cost_amount <= cost_amount` — Cannot return more cost than was issued.

### stock_adjustments

- **Primary key:** (`id`)
- **Unique:**
  - `uq_stock_adjustments_code` (`code`)
- **Indexes:**
  - `idx_stock_adjustments_status_created_at` (`status`, `created_at`) — Adjustment list.
  - `idx_stock_adjustments_type_posted_at` (`type`, `posted_at`) — Loss reports by type.
- **Foreign keys:**
  - `fk_stock_adjustments_warehouse_id`: `warehouse_id` → `warehouses.id`, ON DELETE RESTRICT
  - `fk_stock_adjustments_created_by_admin_id`: `created_by_admin_id` → `admins.id`, ON DELETE RESTRICT
  - `fk_stock_adjustments_posted_by_admin_id`: `posted_by_admin_id` → `admins.id`, ON DELETE RESTRICT

### stock_adjustment_items

- **Primary key:** (`id`)
- **Foreign keys:**
  - `fk_stock_adjustment_items_stock_adjustment_id`: `stock_adjustment_id` → `stock_adjustments.id`, ON DELETE RESTRICT
  - `fk_stock_adjustment_items_product_variant_id`: `product_variant_id` → `product_variants.id`, ON DELETE RESTRICT
  - `fk_stock_adjustment_items_product_variant_unit_id`: `product_variant_unit_id` → `product_variant_units.id`, ON DELETE RESTRICT
  - `fk_stock_adjustment_items_inventory_batch_id`: `inventory_batch_id` → `inventory_batches.id`, ON DELETE RESTRICT
  - `fk_stock_adjustment_items_inventory_batch_balance_id`: `inventory_batch_balance_id` → `inventory_batch_balances.id`, ON DELETE RESTRICT
- **Checks:**
  - `chk_stock_adjustment_items_1`: `quantity_change <> 0` — A line must change something.

### stock_conversions

- **Primary key:** (`id`)
- **Unique:**
  - `uq_stock_conversions_code` (`code`)
  - `uq_stock_conversions_reverses_conversion_id` (`reverses_conversion_id`)
  - `uq_stock_conversions_idempotency_key` (`idempotency_key`)
- **Indexes:**
  - `idx_stock_conversions_converted_at` (`converted_at`) — Conversion list by date.
- **Foreign keys:**
  - `fk_stock_conversions_warehouse_id`: `warehouse_id` → `warehouses.id`, ON DELETE RESTRICT
  - `fk_stock_conversions_order_id`: `order_id` → `orders.id`, ON DELETE RESTRICT
  - `fk_stock_conversions_reverses_conversion_id`: `reverses_conversion_id` → `stock_conversions.id`, ON DELETE RESTRICT
  - `fk_stock_conversions_created_by_admin_id`: `created_by_admin_id` → `admins.id`, ON DELETE RESTRICT

### stock_conversion_items

- **Primary key:** (`id`)
- **Unique:**
  - `uq_stock_conversion_items_stock_conversion_id_line_no` (`stock_conversion_id`, `line_no`)
- **Foreign keys:**
  - `fk_stock_conversion_items_stock_conversion_id`: `stock_conversion_id` → `stock_conversions.id`, ON DELETE RESTRICT
  - `fk_stock_conversion_items_product_variant_id`: `product_variant_id` → `product_variants.id`, ON DELETE RESTRICT
  - `fk_stock_conversion_items_inventory_batch_id`: `inventory_batch_id` → `inventory_batches.id`, ON DELETE RESTRICT
  - `fk_stock_conversion_items_source_variant_unit_id`: `source_variant_unit_id` → `product_variant_units.id`, ON DELETE RESTRICT
  - `fk_stock_conversion_items_target_variant_unit_id`: `target_variant_unit_id` → `product_variant_units.id`, ON DELETE RESTRICT
  - `fk_stock_conversion_items_source_balance_id`: `source_balance_id` → `inventory_batch_balances.id`, ON DELETE RESTRICT
  - `fk_stock_conversion_items_target_balance_id`: `target_balance_id` → `inventory_batch_balances.id`, ON DELETE RESTRICT
  - `fk_stock_conversion_items_svui_pvi`: (`source_variant_unit_id`, `product_variant_id`) → `product_variant_units` (`id`, `product_variant_id`), ON DELETE RESTRICT — guarantees the unit belongs to the variant on the same row
  - `fk_stock_conversion_items_tvui_pvi`: (`target_variant_unit_id`, `product_variant_id`) → `product_variant_units` (`id`, `product_variant_id`), ON DELETE RESTRICT — guarantees the unit belongs to the variant on the same row
- **Checks:**
  - `chk_stock_conversion_items_1`: `source_variant_unit_id <> target_variant_unit_id` — Source and target units differ.
  - `chk_stock_conversion_items_2`: `source_quantity > 0 AND target_quantity > 0` — Positive whole quantities.
  - `chk_stock_conversion_items_3`: `source_quantity * source_conversion_factor = target_quantity * target_conversion_factor` — Quantity is preserved in the reconciliation basis.
  - `chk_stock_conversion_items_4`: `basis_quantity = source_quantity * source_conversion_factor` — Stored basis matches.
  - `chk_stock_conversion_items_5`: `cost_amount >= 0` — No negative cost.

### product_cost_histories

- **Primary key:** (`id`)
- **Indexes:**
  - `idx_product_cost_histories_product_variant_unit_id_effective_at` (`product_variant_unit_id`, `effective_at`) — Cost history of a unit.
  - `idx_product_cost_histories_product_variant_id_effective_at` (`product_variant_id`, `effective_at`) — Cost history of a variant across units.
- **Foreign keys:**
  - `fk_product_cost_histories_product_variant_id`: `product_variant_id` → `product_variants.id`, ON DELETE RESTRICT
  - `fk_product_cost_histories_product_variant_unit_id`: `product_variant_unit_id` → `product_variant_units.id`, ON DELETE RESTRICT
  - `fk_product_cost_histories_inventory_batch_id`: `inventory_batch_id` → `inventory_batches.id`, ON DELETE RESTRICT
  - `fk_product_cost_histories_created_by_admin_id`: `created_by_admin_id` → `admins.id`, ON DELETE RESTRICT

---

## 5. Sales and Orders

### carts

- **Primary key:** (`id`)
- **Unique:**
  - `uq_carts_customer_id` (`customer_id`)
  - `uq_carts_session_token` (`session_token`)
- **Indexes:**
  - `idx_carts_expires_at` (`expires_at`) — Clean-up job.
- **Foreign keys:**
  - `fk_carts_customer_id`: `customer_id` → `customers.id`, ON DELETE CASCADE

### cart_items

- **Primary key:** (`id`)
- **Unique:**
  - `uq_cart_items_cart_id_product_variant_unit_id` (`cart_id`, `product_variant_unit_id`)
- **Foreign keys:**
  - `fk_cart_items_cart_id`: `cart_id` → `carts.id`, ON DELETE CASCADE
  - `fk_cart_items_product_variant_unit_id`: `product_variant_unit_id` → `product_variant_units.id`, ON DELETE RESTRICT
- **Checks:**
  - `chk_cart_items_1`: `quantity > 0` — Positive quantity.

### pos_shifts

- **Primary key:** (`id`)
- **Unique:**
  - `uq_pos_shifts_code` (`code`)
  - `uq_pos_shifts_open_key` (`open_key`)
- **Indexes:**
  - `idx_pos_shifts_status_opened_at` (`status`, `opened_at`) — Shift list.
- **Foreign keys:**
  - `fk_pos_shifts_cashier_admin_id`: `cashier_admin_id` → `admins.id`, ON DELETE RESTRICT
  - `fk_pos_shifts_closed_by_admin_id`: `closed_by_admin_id` → `admins.id`, ON DELETE RESTRICT

### pos_cash_movements

- **Primary key:** (`id`)
- **Foreign keys:**
  - `fk_pos_cash_movements_pos_shift_id`: `pos_shift_id` → `pos_shifts.id`, ON DELETE RESTRICT
  - `fk_pos_cash_movements_created_by_admin_id`: `created_by_admin_id` → `admins.id`, ON DELETE RESTRICT
- **Checks:**
  - `chk_pos_cash_movements_1`: `amount > 0` — Positive amount.

### pos_held_bills

- **Primary key:** (`id`)
- **Indexes:**
  - `idx_pos_held_bills_cashier_admin_id_status` (`cashier_admin_id`, `status`) — A cashier's parked bills.
- **Foreign keys:**
  - `fk_pos_held_bills_cashier_admin_id`: `cashier_admin_id` → `admins.id`, ON DELETE RESTRICT
  - `fk_pos_held_bills_pos_shift_id`: `pos_shift_id` → `pos_shifts.id`, ON DELETE RESTRICT
  - `fk_pos_held_bills_customer_id`: `customer_id` → `customers.id`, ON DELETE RESTRICT

### orders

- **Primary key:** (`id`)
- **Unique:**
  - `uq_orders_code` (`code`)
  - `uq_orders_idempotency_key` (`idempotency_key`)
- **Indexes:**
  - `idx_orders_customer_id_placed_at` (`customer_id`, `placed_at`) — Order history of a customer.
  - `idx_orders_status_placed_at` (`status`, `placed_at`) — Work queues by status.
  - `idx_orders_channel_placed_at` (`channel`, `placed_at`) — Orders by channel.
  - `idx_orders_payment_status_placed_at` (`payment_status`, `placed_at`) — Unpaid orders.
  - `idx_orders_revenue_date_channel` (`revenue_date`, `channel`) — Revenue reports.
  - `idx_orders_placed_at` (`placed_at`) — Date-range search.
  - `idx_orders_customer_phone` (`customer_phone`) — Search by phone.
  - `idx_orders_customer_name` (`customer_name`) — Search by name (prefix).
  - `idx_orders_status_payment_expires_at` (`status`, `payment_expires_at`) — Expire unpaid gateway orders.
  - `idx_orders_debt_status_customer_id` (`debt_status`, `customer_id`) — Orders with outstanding debt.
- **Foreign keys:**
  - `fk_orders_customer_id`: `customer_id` → `customers.id`, ON DELETE RESTRICT
  - `fk_orders_customer_group_id`: `customer_group_id` → `customer_groups.id`, ON DELETE RESTRICT
  - `fk_orders_price_list_id`: `price_list_id` → `price_lists.id`, ON DELETE RESTRICT
  - `fk_orders_pos_shift_id`: `pos_shift_id` → `pos_shifts.id`, ON DELETE RESTRICT
  - `fk_orders_created_by_admin_id`: `created_by_admin_id` → `admins.id`, ON DELETE RESTRICT
- **Checks:**
  - `chk_orders_1`: `grand_total >= 0 AND paid_amount >= 0 AND refunded_amount >= 0 AND credit_amount >= 0` — Non-negative amounts.

### order_items

- **Primary key:** (`id`)
- **Unique:**
  - `uq_order_items_order_id_line_no` (`order_id`, `line_no`)
- **Indexes:**
  - `idx_order_items_product_variant_id_order_id` (`product_variant_id`, `order_id`) — Sales of a variant.
  - `idx_order_items_product_id` (`product_id`) — Sales of a product.
- **Foreign keys:**
  - `fk_order_items_order_id`: `order_id` → `orders.id`, ON DELETE RESTRICT
  - `fk_order_items_product_id`: `product_id` → `products.id`, ON DELETE RESTRICT
  - `fk_order_items_product_variant_id`: `product_variant_id` → `product_variants.id`, ON DELETE RESTRICT
  - `fk_order_items_product_variant_unit_id`: `product_variant_unit_id` → `product_variant_units.id`, ON DELETE RESTRICT
  - `fk_order_items_price_list_id`: `price_list_id` → `price_lists.id`, ON DELETE RESTRICT
  - `fk_order_items_price_list_item_id`: `price_list_item_id` → `price_list_items.id`, ON DELETE RESTRICT
  - `fk_order_items_product_variant_unit_id_product_variant_id`: (`product_variant_unit_id`, `product_variant_id`) → `product_variant_units` (`id`, `product_variant_id`), ON DELETE RESTRICT — guarantees the unit belongs to the variant on the same row
- **Checks:**
  - `chk_order_items_1`: `quantity > 0 AND unit_price >= 0 AND net_amount >= 0` — Valid line.
  - `chk_order_items_2`: `returned_quantity <= quantity` — Cannot return more than sold.

### order_discounts

- **Primary key:** (`id`)
- **Indexes:**
  - `idx_order_discounts_order_id` (`order_id`) — Discounts of an order.
  - `idx_order_discounts_promotion_id` (`promotion_id`) — Promotion effectiveness.
- **Foreign keys:**
  - `fk_order_discounts_order_id`: `order_id` → `orders.id`, ON DELETE RESTRICT
  - `fk_order_discounts_order_item_id`: `order_item_id` → `order_items.id`, ON DELETE RESTRICT
  - `fk_order_discounts_promotion_id`: `promotion_id` → `promotions.id`, ON DELETE RESTRICT
  - `fk_order_discounts_coupon_id`: `coupon_id` → `coupons.id`, ON DELETE RESTRICT
  - `fk_order_discounts_applied_by_admin_id`: `applied_by_admin_id` → `admins.id`, ON DELETE RESTRICT

### order_status_histories

- **Primary key:** (`id`)
- **Indexes:**
  - `idx_order_status_histories_order_id_created_at` (`order_id`, `created_at`) — Order timeline.
- **Foreign keys:**
  - `fk_order_status_histories_order_id`: `order_id` → `orders.id`, ON DELETE RESTRICT

### order_returns

- **Primary key:** (`id`)
- **Unique:**
  - `uq_order_returns_code` (`code`)
- **Indexes:**
  - `idx_order_returns_order_id` (`order_id`) — Returns of an order.
  - `idx_order_returns_status_created_at` (`status`, `created_at`) — Return list.
  - `idx_order_returns_return_date` (`return_date`) — Return reports.
- **Foreign keys:**
  - `fk_order_returns_order_id`: `order_id` → `orders.id`, ON DELETE RESTRICT
  - `fk_order_returns_created_by_admin_id`: `created_by_admin_id` → `admins.id`, ON DELETE RESTRICT
  - `fk_order_returns_completed_by_admin_id`: `completed_by_admin_id` → `admins.id`, ON DELETE RESTRICT

### order_return_items

- **Primary key:** (`id`)
- **Unique:**
  - `uq_order_return_items_ori_oii_ic` (`order_return_id`, `order_item_id`, `item_condition`)
- **Foreign keys:**
  - `fk_order_return_items_order_return_id`: `order_return_id` → `order_returns.id`, ON DELETE RESTRICT
  - `fk_order_return_items_order_item_id`: `order_item_id` → `order_items.id`, ON DELETE RESTRICT
- **Checks:**
  - `chk_order_return_items_1`: `quantity > 0` — Positive quantity.

---

## 6. Payments and Credit

### payment_methods

- **Primary key:** (`id`)
- **Unique:**
  - `uq_payment_methods_code` (`code`)

### payments

- **Primary key:** (`id`)
- **Unique:**
  - `uq_payments_code` (`code`)
  - `uq_payments_idempotency_key` (`idempotency_key`)
- **Indexes:**
  - `idx_payments_order_id_status` (`order_id`, `status`) — Payments of an order.
  - `idx_payments_customer_id_paid_at` (`customer_id`, `paid_at`) — Payments of a customer.
  - `idx_payments_business_date_direction_payment_method_id` (`business_date`, `direction`, `payment_method_id`) — Cash collection reports.
  - `idx_payments_status_created_at` (`status`, `created_at`) — Pending payments to expire.
  - `idx_payments_pos_shift_id_payment_method_id` (`pos_shift_id`, `payment_method_id`) — Shift cash summary.
  - `idx_payments_reference_no` (`reference_no`) — Find by bank/gateway reference.
- **Foreign keys:**
  - `fk_payments_customer_id`: `customer_id` → `customers.id`, ON DELETE RESTRICT
  - `fk_payments_order_id`: `order_id` → `orders.id`, ON DELETE RESTRICT
  - `fk_payments_refund_id`: `refund_id` → `refunds.id`, ON DELETE RESTRICT
  - `fk_payments_original_payment_id`: `original_payment_id` → `payments.id`, ON DELETE RESTRICT
  - `fk_payments_payment_method_id`: `payment_method_id` → `payment_methods.id`, ON DELETE RESTRICT
  - `fk_payments_pos_shift_id`: `pos_shift_id` → `pos_shifts.id`, ON DELETE RESTRICT
  - `fk_payments_received_by_admin_id`: `received_by_admin_id` → `admins.id`, ON DELETE RESTRICT
- **Checks:**
  - `chk_payments_1`: `amount > 0` — Positive amount.

### payment_gateway_transactions

- **Primary key:** (`id`)
- **Unique:**
  - `uq_payment_gateway_transactions_merchant_ref` (`merchant_ref`)
  - `uq_payment_gateway_transactions_gateway_gateway_transaction_id` (`gateway`, `gateway_transaction_id`)
- **Indexes:**
  - `idx_payment_gateway_transactions_payment_id` (`payment_id`) — Attempts of a payment.
- **Foreign keys:**
  - `fk_payment_gateway_transactions_payment_id`: `payment_id` → `payments.id`, ON DELETE RESTRICT

### payment_gateway_callbacks

- **Primary key:** (`id`)
- **Unique:**
  - `uq_payment_gateway_callbacks_gateway_payload_hash` (`gateway`, `payload_hash`)
- **Indexes:**
  - `idx_payment_gateway_callbacks_merchant_ref` (`merchant_ref`) — Callbacks of a transaction.

### refunds

- **Primary key:** (`id`)
- **Unique:**
  - `uq_refunds_code` (`code`)
- **Indexes:**
  - `idx_refunds_order_id` (`order_id`) — Refunds of an order.
  - `idx_refunds_status_created_at` (`status`, `created_at`) — Refunds waiting to be paid.
- **Foreign keys:**
  - `fk_refunds_order_id`: `order_id` → `orders.id`, ON DELETE RESTRICT
  - `fk_refunds_order_return_id`: `order_return_id` → `order_returns.id`, ON DELETE RESTRICT
  - `fk_refunds_customer_id`: `customer_id` → `customers.id`, ON DELETE RESTRICT
  - `fk_refunds_created_by_admin_id`: `created_by_admin_id` → `admins.id`, ON DELETE RESTRICT
- **Checks:**
  - `chk_refunds_1`: `amount > 0 AND refunded_amount >= 0 AND refunded_amount <= amount` — Valid amounts.

### customer_credit_accounts

- **Primary key:** (`id`)
- **Unique:**
  - `uq_customer_credit_accounts_customer_id` (`customer_id`)
- **Indexes:**
  - `idx_customer_credit_accounts_balance` (`balance`) — Debtor list, largest first.
- **Foreign keys:**
  - `fk_customer_credit_accounts_customer_id`: `customer_id` → `customers.id`, ON DELETE RESTRICT
- **Checks:**
  - `chk_customer_credit_accounts_1`: `balance >= 0` — A customer cannot have a negative debt (no store credit).

### credit_transactions

- **Primary key:** (`id`)
- **Unique:**
  - `uq_credit_transactions_code` (`code`)
  - `uq_credit_transactions_reverses_transaction_id` (`reverses_transaction_id`)
  - `uq_credit_transactions_credit_account_id_sequence_no` (`credit_account_id`, `sequence_no`)
- **Indexes:**
  - `idx_credit_transactions_customer_id_occurred_at` (`customer_id`, `occurred_at`) — Customer statement.
  - `idx_credit_transactions_type_business_date` (`type`, `business_date`) — Debt created / collected per period.
- **Foreign keys:**
  - `fk_credit_transactions_credit_account_id`: `credit_account_id` → `customer_credit_accounts.id`, ON DELETE RESTRICT
  - `fk_credit_transactions_customer_id`: `customer_id` → `customers.id`, ON DELETE RESTRICT
  - `fk_credit_transactions_order_id`: `order_id` → `orders.id`, ON DELETE RESTRICT
  - `fk_credit_transactions_payment_id`: `payment_id` → `payments.id`, ON DELETE RESTRICT
  - `fk_credit_transactions_order_return_id`: `order_return_id` → `order_returns.id`, ON DELETE RESTRICT
  - `fk_credit_transactions_reverses_transaction_id`: `reverses_transaction_id` → `credit_transactions.id`, ON DELETE RESTRICT
  - `fk_credit_transactions_created_by_admin_id`: `created_by_admin_id` → `admins.id`, ON DELETE RESTRICT
- **Checks:**
  - `chk_credit_transactions_1`: `amount <> 0` — No empty entries.

### customer_debts

- **Primary key:** (`id`)
- **Unique:**
  - `uq_customer_debts_order_id` (`order_id`)
- **Indexes:**
  - `idx_customer_debts_customer_id_status_opened_at` (`customer_id`, `status`, `opened_at`) — Oldest-first allocation of a repayment.
  - `idx_customer_debts_status_opened_at` (`status`, `opened_at`) — Ageing report.
- **Foreign keys:**
  - `fk_customer_debts_credit_account_id`: `credit_account_id` → `customer_credit_accounts.id`, ON DELETE RESTRICT
  - `fk_customer_debts_customer_id`: `customer_id` → `customers.id`, ON DELETE RESTRICT
  - `fk_customer_debts_order_id`: `order_id` → `orders.id`, ON DELETE RESTRICT
  - `fk_customer_debts_opening_transaction_id`: `opening_transaction_id` → `credit_transactions.id`, ON DELETE RESTRICT
- **Checks:**
  - `chk_customer_debts_1`: `settled_amount >= 0 AND settled_amount <= original_amount` — Cannot settle more than is owed.

### credit_allocations

- **Primary key:** (`id`)
- **Unique:**
  - `uq_credit_allocations_credit_transaction_id_customer_debt_id` (`credit_transaction_id`, `customer_debt_id`)
- **Indexes:**
  - `idx_credit_allocations_customer_debt_id` (`customer_debt_id`) — Settlement history of a receivable.
- **Foreign keys:**
  - `fk_credit_allocations_credit_transaction_id`: `credit_transaction_id` → `credit_transactions.id`, ON DELETE RESTRICT
  - `fk_credit_allocations_customer_debt_id`: `customer_debt_id` → `customer_debts.id`, ON DELETE RESTRICT

---

## 7. Marketing and System

### promotions

- **Primary key:** (`id`)
- **Unique:**
  - `uq_promotions_code` (`code`)
- **Indexes:**
  - `idx_promotions_is_active_starts_at_ends_at` (`is_active`, `starts_at`, `ends_at`) — Promotions running now.
  - `idx_promotions_type` (`type`)
- **Foreign keys:**
  - `fk_promotions_created_by_admin_id`: `created_by_admin_id` → `admins.id`, ON DELETE SET NULL

### coupons

- **Primary key:** (`id`)
- **Unique:**
  - `uq_coupons_code` (`code`)
- **Foreign keys:**
  - `fk_coupons_promotion_id`: `promotion_id` → `promotions.id`, ON DELETE RESTRICT

### promotion_targets

- **Primary key:** (`id`)
- **Unique:**
  - `uq_promotion_targets_promotion_id_target_type_target_id` (`promotion_id`, `target_type`, `target_id`)
- **Indexes:**
  - `idx_promotion_targets_target_type_target_id` (`target_type`, `target_id`) — Promotions touching a product/category.
- **Foreign keys:**
  - `fk_promotion_targets_promotion_id`: `promotion_id` → `promotions.id`, ON DELETE CASCADE

### promotion_customer_groups

- **Primary key:** (`promotion_id`, `customer_group_id`)
- **Indexes:**
  - `idx_promotion_customer_groups_customer_group_id` (`customer_group_id`) — Reverse lookup.
- **Foreign keys:**
  - `fk_promotion_customer_groups_promotion_id`: `promotion_id` → `promotions.id`, ON DELETE CASCADE
  - `fk_promotion_customer_groups_customer_group_id`: `customer_group_id` → `customer_groups.id`, ON DELETE RESTRICT

### promotion_usages

- **Primary key:** (`id`)
- **Unique:**
  - `uq_promotion_usages_promotion_id_order_id` (`promotion_id`, `order_id`)
- **Indexes:**
  - `idx_promotion_usages_promotion_id_customer_id_status` (`promotion_id`, `customer_id`, `status`) — Per-customer limit check.
  - `idx_promotion_usages_coupon_id_status` (`coupon_id`, `status`) — Per-code limit check.
- **Foreign keys:**
  - `fk_promotion_usages_promotion_id`: `promotion_id` → `promotions.id`, ON DELETE RESTRICT
  - `fk_promotion_usages_coupon_id`: `coupon_id` → `coupons.id`, ON DELETE RESTRICT
  - `fk_promotion_usages_customer_id`: `customer_id` → `customers.id`, ON DELETE RESTRICT
  - `fk_promotion_usages_order_id`: `order_id` → `orders.id`, ON DELETE RESTRICT

### sliders

- **Primary key:** (`id`)
- **Indexes:**
  - `idx_sliders_is_active_sort_order` (`is_active`, `sort_order`) — Slides to display.

### banners

- **Primary key:** (`id`)
- **Indexes:**
  - `idx_banners_position_is_active_sort_order` (`position`, `is_active`, `sort_order`) — Banners of a position.

### pages

- **Primary key:** (`id`)
- **Unique:**
  - `uq_pages_slug` (`slug`)
- **Foreign keys:**
  - `fk_pages_updated_by_admin_id`: `updated_by_admin_id` → `admins.id`, ON DELETE SET NULL

### notifications

- **Primary key:** (`id`)
- **Indexes:**
  - `idx_notifications_notifiable_type_notifiable_id_read_at` (`notifiable_type`, `notifiable_id`, `read_at`) — Unread notifications of a user.

### notification_templates

- **Primary key:** (`id`)
- **Unique:**
  - `uq_notification_templates_event_channel_audience` (`event`, `channel`, `audience`)

### notification_logs

- **Primary key:** (`id`)
- **Unique:**
  - `uq_notification_logs_dedupe_key` (`dedupe_key`)
- **Indexes:**
  - `idx_notification_logs_status_created_at` (`status`, `created_at`) — Failed/queued notifications.
  - `idx_notification_logs_related_type_related_id` (`related_type`, `related_id`) — Notifications of a record.

### settings

- **Primary key:** (`id`)
- **Unique:**
  - `uq_settings_group_key` (`group`, `key`)
- **Foreign keys:**
  - `fk_settings_updated_by_admin_id`: `updated_by_admin_id` → `admins.id`, ON DELETE SET NULL

### audit_logs

- **Primary key:** (`id`)
- **Indexes:**
  - `idx_audit_logs_auditable_type_auditable_id_created_at` (`auditable_type`, `auditable_id`, `created_at`) — History of one record.
  - `idx_audit_logs_actor_type_actor_id_created_at` (`actor_type`, `actor_id`, `created_at`) — Actions of one user.
  - `idx_audit_logs_module_action_created_at` (`module`, `action`, `created_at`) — Filter by action.
  - `idx_audit_logs_created_at` (`created_at`) — Date-range browsing.

### idempotency_keys

- **Primary key:** (`id`)
- **Unique:**
  - `uq_idempotency_keys_scope_key` (`scope`, `key`)
- **Indexes:**
  - `idx_idempotency_keys_expires_at` (`expires_at`) — Clean-up job.

### document_sequences

- **Primary key:** (`id`)
- **Unique:**
  - `uq_document_sequences_doc_type_period` (`doc_type`, `period`)

### daily_sales_summaries

- **Primary key:** (`id`)
- **Unique:**
  - `uq_daily_sales_summaries_business_date_channel` (`business_date`, `channel`)

### daily_product_sales_summaries

- **Primary key:** (`id`)
- **Unique:**
  - `uq_daily_product_sales_summaries_bd_c_pvui` (`business_date`, `channel`, `product_variant_unit_id`)
- **Indexes:**
  - `idx_daily_product_sales_summaries_pvi_bd` (`product_variant_id`, `business_date`) — Sales trend of a variant.
  - `idx_daily_product_sales_summaries_product_id_business_date` (`product_id`, `business_date`) — Sales trend of a product.
- **Foreign keys:**
  - `fk_daily_product_sales_summaries_product_id`: `product_id` → `products.id`, ON DELETE RESTRICT
  - `fk_daily_product_sales_summaries_product_variant_id`: `product_variant_id` → `product_variants.id`, ON DELETE RESTRICT
  - `fk_daily_product_sales_summaries_product_variant_unit_id`: `product_variant_unit_id` → `product_variant_units.id`, ON DELETE RESTRICT

---

## Totals

| Item | Count |
|---|---|
| Tables | 82 |
| Unique constraints | 78 |
| Secondary and full-text indexes (explicit) | 110 |
| Foreign keys | 187 |
| Check constraints | 34 |
