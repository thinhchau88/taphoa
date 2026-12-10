# Promotion Management (Phase 10)

Coupon-code promotions (`App\Modules\Promotion`): admin CRUD, eligibility rules, stacking rules, usage limits and usage bookkeeping. Resolves open decision **D-08** (promotion stacking) with the Phase 1 recommendation, now defined and enforced in code.

## 1. Model

| Table | Purpose |
|---|---|
| `promotions` | Code, name, `discount_type` (`PERCENT` \| `FIXED`), `discount_value`, `scope`, `min_order_amount`, `is_stackable`, `applies_to_all_groups`, `usage_limit_total`, `usage_limit_per_customer`, `used_count` (cached), `starts_at`/`ends_at` (UTC), `is_active`, `created_by_admin_id` |
| `promotion_targets` | `PRODUCT` or `CATEGORY` ids a PRODUCT/CATEGORY-scope promotion applies to (unique per promotion/type/id) |
| `promotion_customer_groups` | Customer groups allowed when `applies_to_all_groups = 0` |
| `promotion_usages` | One row per use: promotion, customer, order (unique), discount amount, status `APPLIED` \| `REVERTED`, `reverted_at` |

Migration `2026_12_10_000700_*` is additive: existing rows (e.g. `CHAO2026`) become ORDER-scope, all groups, unlimited, non-stackable. Promotions are never deleted (they are referenced by usages); they are switched off.

## 2. Rules (enforced by `PromotionService::evaluate`)

1. **Code** is matched case-insensitively; it must be active and inside `starts_at ≤ now ≤ ends_at`.
2. **Customer group:** when `applies_to_all_groups = 0` the buyer's group must be listed.
3. **Usage limits:** total (`used_count < usage_limit_total`) and per customer (APPLIED usages of that customer). Re-checked under a row lock when the usage is reserved, so two concurrent checkouts cannot both take the last slot.
4. **Scope:** `ORDER` = every line; `PRODUCT` = lines whose product is a target; `CATEGORY` = lines whose product's category is a target **or a descendant** of one.
5. **Eligible amount** = sum of `quantity × unit price` of in-scope lines that pass the stacking rule (§3). If it is zero the code is rejected (`promotion.not_applicable`).
6. **Minimum order amount** is compared with the **eligible amount**, not the whole cart (so a "snacks only" coupon with a 50,000 minimum needs 50,000 of snacks).
7. **Discount:** `PERCENT` → `round(eligible × value / 100)`, `FIXED` → value; never more than the eligible amount. Money uses the shared `Money` class (whole đồng, half-up).

## 3. Stacking rules

| Rule | Behaviour |
|---|---|
| One coupon per order | The checkout accepts a single `promo_code`; there is no way to combine two coupons. |
| Special prices | By default (`is_stackable = 0`) a promotion discounts **only lines priced from the base (retail) price list at the single-unit tier** (`min_quantity = 1`). Lines priced from another list (wholesale, personal list) or at a quantity tier are excluded. Tick *Cho phép cộng dồn* (`is_stackable = 1`) to allow the promotion on top of wholesale/tier prices. |
| Manual discounts | Coupons exist only on the online checkout. POS uses manual line/order discounts guarded by `pos.discount`; the two never combine because the POS does not accept coupon codes. |
| Free shipping | Handled by the settings (`shipping.free_threshold`), not by promotions; independent of coupons. |

The discount is passed to the Sales engine as the order-level discount, which spreads it over **all** lines pro rata (largest remainder). For PRODUCT/CATEGORY promotions the amount is computed on eligible lines only, but its allocation across lines in reports is proportional to every line.

## 4. Usage lifecycle

1. `evaluate()` – read-only validation, returns the discount.
2. `reserveUsage()` – locks the promotion, re-checks limits, inserts an `APPLIED` usage (order null) and increments `used_count`.
3. Order placement (`SaleCheckout::placeOnlineOrder`). If it throws, the checkout calls `releaseUsage()`.
4. `attachOrder()` binds the usage to the order. An idempotent replay (the order already has a usage) releases the extra reservation.
5. Cancelling the order raises `OrderCancelled`; `RevertPromotionUsageOnCancel` calls `revertForOrder()`: usage → `REVERTED`, `used_count` decremented. Idempotent.

Limitation: if the process dies between `reserveUsage()` and `attachOrder()`/`releaseUsage()`, an unattached `APPLIED` usage remains and holds a slot until an admin intervenes; there is no expiry job yet.

## 5. Admin

Routes (`/admin/promotions…`):

| Route name | Permission |
|---|---|
| `admin.promotions.index` (GET list, filters `q`, `status` = active / scheduled / expired / inactive) | `promotion.view` |
| `admin.promotions.create`, `.store`, `.edit`, `.update`, `.toggle` (POST) | `promotion.manage` |

`promotion.manage` is granted to Super Admin and the Manager role (top-up on existing databases by `RolePermissionSeeder`). Create/update/toggle are written to `audit_logs` (`promotion.created`, `.updated`, `.activated`, `.deactivated`) with before/after snapshots. Form input is validated by `SavePromotionRequest` (unique code `A-Z0-9_-`, percent ≤ 100, value > 0, `ends_at` after `starts_at`, targets required for PRODUCT/CATEGORY, groups required when restricted). Dates are entered in shop time and stored in UTC (`BusinessTime`).

## 6. Public API of the module

`Contracts\PromotionDirectory` (storefront): `listActive`, `evaluate`, `reserveUsage`, `attachOrder`, `releaseUsage`, `revertForOrder`. `Contracts\PromotionAdmin` (admin): `list`, `find`, `create`, `update`, `setActive`. The legacy `calculateDiscount()` was replaced by `evaluate()`.

## 7. Tests

`tests/Feature/Promotion/PromotionManagementTest.php`: RBAC, CRUD with audit and filters, validation, percent/fixed/cap/minimum, period and inactive, product and category scope (including child categories), group restriction, stacking (wholesale and tier exclusion, stackable override), total and per-customer limits, release, lock re-check, checkout recording, per-customer block, revert on cancellation, usage release when placement fails, seeded `CHAO2026` compatibility.
