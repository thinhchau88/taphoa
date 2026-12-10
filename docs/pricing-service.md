# Pricing Service

Implemented by `App\Modules\Pricing\Services\PricingService` (bound to `App\Modules\Pricing\Contracts\PriceResolver` and `PriceListDirectory`).

## 1. Single Source of Truth

All channels (Admin, Storefront catalog foundation, and upcoming Cart/Sales/POS) resolve selling prices exclusively through `PriceResolver::resolve(PriceQuery)` or `resolveOrFail(PriceQuery)`. Frontend prices are never trusted.

## 2. Resolution Algorithm

Given `PriceQuery(variantUnitId, quantity, customerId, customerGroupId, customerPriceListId, at)`:

1. Validate `quantity >= 1`.
2. Determine the buyer's target price list:
   - `customerPriceListId` (explicit override on query or `customers.price_list_id`), otherwise
   - `customer_groups.default_price_list_id` for the customer's group, otherwise
   - the registration-default group's price list for guests.
3. Verify the target `PriceList` exists, is not soft-deleted, has `is_active = true`, and is effective at `at` (`starts_at <= at` and `ends_at === null || ends_at > at`). If not, return `ResolvedPrice::missing(...)`.
4. Query `price_list_items` matching `(price_list_id, product_variant_unit_id)` with `min_quantity <= quantity`, `starts_at <= at`, and (`ends_at IS NULL || ends_at > at`), ordered by `min_quantity DESC, starts_at DESC, id DESC`.
5. If found, return `ResolvedPrice::resolved(...)` with `Money` unit price, list metadata, tier `min_quantity`, and explanation array. Otherwise return `ResolvedPrice::missing(...)`.
