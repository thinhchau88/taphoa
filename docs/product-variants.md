# Product Variants & Dynamic Attributes

Implemented in Phase 5 (`Product` module).

## 1. Dynamic Attributes

- `attributes` (`code`, `name`, `input_type`: `SELECT` | `TEXT` | `NUMBER`, `is_variant_defining`, `is_filterable`, `is_visible`, `sort_order`).
- `attribute_values` (`attribute_id`, `value`, `slug`, optional `color_hex`, `sort_order`).
- Supports any store-defined attribute such as Flavor, Color, Size, Capacity, Weight, or Packaging.
- Admin routes: `/admin/attributes`.

## 2. Product Variants & Packaging Units

- **Minimum variant invariant:** Every product has at least one sellable variant (`product_variants`), including an automatic default variant (`is_default = true`, `option_signature = ''`) when creating a `SIMPLE` product. Deleting the sole remaining variant is blocked.
- **Variant combinations:** `ProductCatalog::generateVariants()` computes the Cartesian product of selected attribute values, builds a canonical `option_signature` (`attribute_id:value_id` sorted by `attribute_id`) to prevent duplicates, and creates variants with unique SKUs.
- **Units (`product_variant_units`):** Each variant has at least one basis unit (`is_basis = true`, `conversion_factor = 1` enforced by generated `basis_key` and check constraints) and can have additional packaging units (e.g., pack, carton) with positive integer `conversion_factor`.
- **Barcodes (`product_barcodes`):** Globally unique barcodes attached to `product_variant_units`.
