# Order Management (Phase 7)

Unified order management (`App\Modules\Order`) for `ONLINE` and `POS` channels.

## 1. Snapshots & Immutability
Every order and order line captures full point-in-time snapshots:
- **Order header (`orders`):** `customer_name`, `customer_phone`, `customer_email`, `customer_group_*`, `price_list_*`, `delivery_*` address fields, `payment_method_code`, and monetary totals.
- **Order lines (`order_items`):** `product_id`, `product_variant_id`, `product_variant_unit_id`, `sku`, `barcode`, `product_name`, `variant_name`, `variant_attributes`, `unit_name`, `conversion_factor`, `price_list_id`, `quantity`, `unit_price`, `discount_amount`, `order_discount_allocated`, `line_total`, `net_amount`, `unit_cost`, `cost_total`.
- **Batch cost allocations (`order_item_allocations`):** Exact `inventory_batch_id`, `inventory_batch_balance_id`, `quantity`, `unit_cost`, and `total_cost` issued by FEFO.
- Updating products, variants, or price lists never mutates existing orders.

## 2. Independent Status Dimensions
- `status`: `PENDING`, `CONFIRMED`, `PROCESSING`, `SHIPPING`, `DELIVERED`, `COMPLETED`, `CANCELLED`
- `payment_status`: `UNPAID`, `PARTIALLY_PAID`, `PAID`, `FAILED`, `REFUNDED`, `PARTIALLY_REFUNDED`
- `inventory_status`: `NOT_ALLOCATED`, `RESERVED`, `ISSUED`, `RELEASED`, `PARTIALLY_RETURNED`, `RETURNED`
- `debt_status`: `NONE`, `OUTSTANDING`, `SETTLED`, `WRITTEN_OFF`

## 3. Admin Foundation
- Routes: `/admin/orders`, `/admin/orders/{orderId}`, `/admin/orders/{orderId}/transition`, `/admin/orders/{orderId}/cancel`.
- Policy & middleware permissions: `order.view`, `orders.view`, `orders.update`, `order.cancel`.
