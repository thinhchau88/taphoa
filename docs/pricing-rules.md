# Pricing Rules

Implemented in Phase 5 (`Pricing` and `Customer` modules).

## 1. Flexible Customer Groups & Price Lists

- Pricing is fully data-driven — never hardcoded to only retail and wholesale.
- Admins manage `customer_groups` (`/admin/customer-groups`), each linked to a `default_price_list_id`.
- Admins manage `price_lists` (`/admin/price-lists`) with `code`, `name`, `is_active`, and effective period (`starts_at`, `ends_at`).

## 2. Quantity Tiers & Period Rules

- Prices are stored in `price_list_items` per `(price_list_id, product_variant_unit_id, min_quantity, starts_at)`.
- **Validations:**
  - `min_quantity >= 1` and `price >= 0`.
  - `ends_at` (when set) must be strictly after `starts_at`.
  - **No ambiguous overlapping quantity ranges:** within overlapping effective windows for the same list and unit, higher `min_quantity` tiers cannot have a higher unit price than lower tiers.
  - Updating the price for an existing `min_quantity` closes the previous open/earlier row (`ends_at = new starts_at`, `closed_by_admin_id`) and inserts a new row.

## 3. Historical Independence & Missing Prices

- `price_list_items` is append-only; past price rows are never overwritten or deleted.
- Resolving a price at a historical timestamp returns the price effective at that time, unaffected by subsequent price edits.
- **Strict group isolation:** If a customer's assigned or group price list is inactive, expired, or missing a price for the requested unit, `PricingService` explicitly reports a missing price (`ResolvedPrice::missing(...)`) and **never silently uses a different customer group's price**.
