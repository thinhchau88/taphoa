# Project Progress

Grocery E-commerce & POS Management System

_Last updated: 2026-12-16 (Admin & Customer Account UX Improvements — Batch UX-2 Final)_

## Current phase

**Admin & Customer Account UX Improvements — Both Batches (`UX-1 → UX-2`) Delivered (0 migrations, maintained at 38 migrations).**

- **Batch UX-2 (2026-12-16):** Zero migrations (maintained at **38**). Extended `StockQuery::listTransactions()` & `InventoryQueryService::listTransactions()` with SQL product-name/SKU search and local-date range filtering (`BusinessTime::utcRangeForDates()`); upgraded `/admin/inventory/transactions` with filter bar and permission-aware clickable links (`GOODS_RECEIPT`, `ORDER`, `STOCK_CONVERSION`, `STOCK_ADJUSTMENT`); created reusable sticky `<x-storefront.account-layout>` applied consistently across `/account`, `/account/orders`, `/account/orders/{id}`, `/account/password`, and logged-in `/yeu-thich`; added color-coded status badge CSS classes & `<x-storefront.status-badge>` across Order History, Order Detail, and Order Tracking.
- Verified after final Batch UX-2 edit: **38 migrations** (0 schema changes); `npm run build` clean (2.62s); `pint --test` passed; Larastan Level 6 clean (**507/507 files, 0 errors**); PHPUnit (**312 passed, 0 skipped, 0 failed** across full regression run + `InventoryHistoryAndAccountUxTest` 2/2) — including `QueryCountTest` (7/7), `ModuleBoundaryTest` (3/3), `AdminRouteGuardTest` (3/3), `FinancialReconciliationTest` (8/8, all **32** SQL invariants), `SecurityRegressionTest` (16/16), zero regressions.
- Consolidated PM review report exported to `docs/improvements/reports/batch-ux2-report.md`.
- **Batch UX-1 (2026-12-16):** Approved. Product list thumbnail/link/batched stock column, bulk related products, searchable pricing combobox, and quick price setup on product detail.
- **Category & Goods Receipt Enhancements (`CG-1 → CG-2`, 2026-12-13/14):** Both batches delivered & pushed (`72fa41b`), plus Admin Unit Management (`/admin/units`) and soft-deleted variant fix in `ProductService`.

### Admin & Customer Account UX Batches Status

| Batch | Scope | Status | Date | Deliverables |
|---|---|---|---|---|
| Plan | Audit & Implementation Plan (0 migrations) | Approved | 2026-12-16 | `docs/improvements/ADMIN_AND_ACCOUNT_UX_PLAN.md` |
| Batch UX-1 | Product List Thumbnail/Link/Stock Column, Bulk Related Products, Searchable Pricing Combobox, Quick Price Setup | Approved | 2026-12-16 | `StockQuery.php`, `InventoryQueryService.php`, `PriceListDirectory.php`, `PricingService.php`, `ProductCatalog.php`, `ProductService.php`, `ProductController.php`, `Product/Routes/admin.php`, `admin/product/{index,form}.blade.php`, `admin/pricing/items.blade.php`, `AdminProductAndPricingUxTest.php`, `docs/improvements/reports/batch-ux1-report.md` |
| Batch UX-2 | Inventory History Search & Clickable Reference Links, Sticky Customer Account Sidebar, Color-Coded Order Status Badges | Done, pending final review | 2026-12-16 | `StockQuery.php`, `InventoryQueryService.php`, `InventoryController.php`, `admin/inventory/transactions.blade.php`, `components/storefront/{account-layout,status-badge}.blade.php`, `storefront/account/{index,orders,order-show,password}.blade.php`, `storefront/wishlist/{index,_content}.blade.php`, `storefront/orders/track.blade.php`, `storefront/app.css`, `InventoryHistoryAndAccountUxTest.php`, `docs/improvements/reports/batch-ux2-report.md` |

### Category & Goods Receipt Batches Status

| Batch | Scope | Status | Date | Deliverables |
|---|---|---|---|---|
| Plan | Audit & Implementation Plan (Category + Goods Receipt) | Approved | 2026-12-13 | `docs/improvements/CATEGORY_AND_RECEIPT_PLAN.md` |
| Batch CG-1 | Category HTTP 500 Fix, Banner/Thumbnail/Description, Storefront `/danh-muc/{slug}`, Homepage Thumbnails (+1 migration) | Approved | 2026-12-13 | `2026_12_13_000960_add_banner_path_to_categories_table.php`, `Category.php`, `CategoryData.php`, `CategoryService.php`, `CategoryController.php`, `StoreCategoryRequest.php`, `UpdateCategoryRequest.php`, `admin/category/index.blade.php`, `admin/category/form.blade.php`, `CatalogController.php`, `Sales/Routes/storefront.php`, `storefront/catalog/category.blade.php`, `storefront/home.blade.php`, `storefront/app.css`, `AdminCategoryTest.php`, `StorefrontCategoryPageTest.php`, `docs/improvements/reports/batch-cg1-report.md` |
| Batch CG-2 | Goods Receipt Multi-Item Creation UX, Detail View & Multi-Photo Confirmation Upload (+1 migration) | Done, pending final review | 2026-12-14 | `2026_12_14_000970_create_goods_receipt_images_table.php`, `GoodsReceiptImage.php`, `GoodsReceipt.php`, `GoodsReceiptData.php`, `GoodsReceiptItemData.php`, `GoodsReceiptImageData.php`, `GoodsReceiptDetailData.php`, `GoodsReceiptPort.php`, `GoodsReceiptService.php`, `GoodsReceiptController.php`, `Inventory/Routes/admin.php`, `admin/inventory/receipts/{index,create,show}.blade.php`, `GoodsReceiptEnhancementTest.php`, `docs/improvements/reports/batch-cg2-report.md` |

### Stock Conversion Batches Status

| Batch | Scope | Status | Date | Deliverables |
|---|---|---|---|---|
| Plan | Multi-Unit Packaging & Stock Conversion Plan (`SC-1 → SC-3`) | Approved | 2026-12-12 | `docs/improvements/STOCK_CONVERSION_PLAN.md` |
| Batch SC-1 | Multi-Unit Packaging Management on Products (`Product` module + Admin UI) | Approved | 2026-12-12 | `ProductCatalog.php`, `VariantUnitData.php`, `ProductService.php`, `StoreVariantUnitRequest.php`, `UpdateVariantUnitRequest.php`, `ProductController.php`, `Product/Routes/admin.php`, `admin/product/form.blade.php`, `BatchSC1VariantUnitManagementTest.php`, `docs/improvements/reports/batch-sc1-report.md` |
| Batch SC-2 | Stock Conversion Core, Reversal, Admin `/admin/stock-conversions`, Reconciler & Concurrency (+1 migration) | Approved | 2026-12-12 | `2026_12_13_000940_create_stock_conversions_tables.php`, `InventoryTransactionType.php`, `StockConversion.php`, `StockConversionItem.php`, `StockConverted.php`, `StockConversionPort.php`, `StockConversionService.php`, `StockConversionController.php`, `StoreStockConversionRequest.php`, `ReverseStockConversionRequest.php`, `admin/inventory/conversions/`, `OrderService.php`, `Reconciler.php`, `StockConversionTest.php`, `ConcurrencyTest.php`, `docs/improvements/reports/batch-sc2-report.md` |
| Batch SC-3 | Shortage Alternatives Advisory + POS Quick-Convert Modal + Operational Docs | Done, pending final review | 2026-12-13 | `AlternativeUnitAvailabilityData.php`, `StockQuery.php`, `InventoryQueryService.php`, `StockAllocationService.php`, `SaleQuoteService.php`, `PosProductItemData.php`, `PosCatalogService.php`, `PosCartService.php`, `PosController.php`, `POS/Routes/pos.php`, `pos/index.blade.php`, `BatchSC3PosQuickConversionAndAlertsTest.php`, `stock-workflows.md`, `admin-guide.md`, `pos-guide.md`, `docs/improvements/reports/stock-conversion-final-report.md` |

### Improvement Batches Status (Completed)

| Batch | Scope | Status | Date | Deliverables |
|---|---|---|---|---|
| Audit | UI/UX & System Improvement Audit | Approved | 2026-12-12 | `docs/improvements/IMPROVEMENT_AUDIT.md`, `docs/improvements/ui-ux-design-audit.md` |
| Batch 1 | Single Top Image-only Slider (10s), Banners & Idempotent Demo Seeder, Header/Nav Polish, Service Strip, Reusable `<x-storefront.product-card>` | Approved | 2026-12-12 | `home.blade.php`, `catalog/index.blade.php`, `product-card.blade.php`, `storefront.blade.php`, `admin/slider/_fields.blade.php`, `BannerDemoSeeder.php`, `storefront/app.css`, `storefront/app.js`, `Batch1HomepageSliderBannerTest.php`, `docs/ui-validation/batch1/` |
| Batch 2 | Phase C (Header Mini Cart Drawer & Cart Page Polish) + Phase G (Unit-Isolated Stock Availability) | Approved | 2026-12-12 | `StockQuery.php`, `InventoryQueryService.php`, `StockAllocationService.php`, `CartService.php`, `CartController.php`, `StorefrontCatalogService.php`, `CatalogController.php`, `SaleQuoteService.php`, `mini-cart-body.blade.php`, `cart/index.blade.php`, `catalog/show.blade.php`, `storefront.blade.php`, `Batch2MiniCartAndStockAvailabilityTest.php`, `docs/improvements/reports/batch-2-report.md` |
| Batch 3 | Phase E (Multi-Image Products & Product Detail Polish) + Phase H (Directional Related Products) | Approved | 2026-12-12 | `2026_12_12_000910_create_product_relations_table.php`, `ProductRelation.php`, `RelatedProductLinkData.php`, `ProductCatalog.php`, `ProductService.php`, `ProductController.php`, `Product/Routes/admin.php`, `admin/product/form.blade.php`, `StorefrontCatalogService.php`, `catalog/show.blade.php`, `Batch3ProductImagesAndRelatedProductsTest.php`, `docs/improvements/reports/batch-3-report.md` |
| Batch 4 | Phase D (Product-Level Discounts & Single-Coupon Combination) | Approved | 2026-12-12 | `2026_12_12_000920_create_product_discounts_table.php`, `ProductDiscount.php`, `ProductDiscountService.php`, `ProductDiscountController.php`, `SaveProductDiscountRequest.php`, `admin/product-discount/`, `PromotionService.php`, `CartService.php`, `SaleQuoteService.php`, `StorefrontCatalogService.php`, `CartController.php`, `CheckoutController.php`, `Batch4ProductDiscountsAndCouponTest.php`, `docs/improvements/reports/batch-4-report.md` |
| Batch 5 | Phase F (Wishlist — DB + Guest Session Merge + Final Regression, Concurrency & Visual Verification) | Approved | 2026-12-12 | `2026_12_12_000930_create_wishlists_table.php`, `Wishlist.php`, `WishlistContract.php`, `WishlistService.php`, `WishlistEntryData.php`, `WishlistController.php`, `storefront/wishlist/index.blade.php`, `StockAllocationService.php` (deadlock fix), `Batch5WishlistTest.php`, `data-dictionary.md`, `database-erd.md`, `docs/improvements/reports/batch-5-report.md` |

**Phase 12 — Final QA, security, performance & deployment: delivered, awaiting final review.**

271 automated tests pass (2,807 assertions, 0 failed, 0 skipped); Pint and Larastan clean. Phase 12 found and fixed 7 financial/inventory defects, 1 High + 4 Medium security findings and several performance problems (details in `qa-financial-inventory.md`, `security-audit.md`, `performance.md`). **The system is NOT declared production-ready**: see "Phase 12 remaining risks" below (no real-provider run, MySQL 8 never tested, known functional gaps).

## Completed phases

| Phase | Title | Status | Date | Deliverables |
|---|---|---|---|---|
| 1 | Business analysis and design analysis | Approved | 2026-11-28 | `requirements.md`, `business-rules.md`, `business-workflows.md`, `design-inventory.md`, `design-analysis.md`, `module-analysis.md`, `mvp-scope.md` |
| 2 | Database design and system architecture (with the multi-unit inventory correction) | Approved | 2026-11-28 | `database-design.md`, `data-dictionary.md`, `database-indexes.md`, `database-erd.md`, `architecture.md`, `module-responsibilities.md`, `financial-calculations.md`, `order-lifecycle.md`, `payment-lifecycle.md`, `inventory-lifecycle.md`, `credit-management.md`, `architecture-diagrams/` |
| 3 | Laravel project foundation | Approved | 2026-12-05 | Laravel 12 application, module foundation, shared kernel, 7 foundation tables + framework tables, 4 seeders, storefront and admin layouts, 21 shared components, tests, quality tooling, `README.md`, `installation.md` |
| 4 | Authentication and authorization | Approved | 2026-12-07 | Separate `customer` and `admin` guards/brokers, `Auth`, `Admin`, `Role`, `Customer` modules, 10 new tables (`admins`, `roles`, `permissions`, `role_permissions`, `admin_roles`, `admin_password_reset_tokens`, `customer_password_reset_tokens`, `auth_login_logs`, `customers`, `customer_group_histories`), 3 new seeders, storefront & admin auth/management views, `authentication.md`, `authorization.md`, `roles-and-permissions.md` |
| 5 | Product catalog and pricing | Approved | 2026-12-07 | `Category`, `Brand`, `Product`, `Pricing`, `Sales` (`StorefrontCatalogService`), `CustomerGroupController`, 14 new tables (`categories`, `brands`, `units`, `attributes`, `attribute_values`, `products`, `product_attributes`, `product_attribute_values`, `product_variants`, `product_variant_attribute_values`, `product_variant_units`, `product_barcodes`, `product_images`, `price_list_items`), `UnitSeeder`, Admin UI for catalog & pricing, `product-management.md`, `product-variants.md`, `pricing-rules.md`, `pricing-service.md` |
| 6 | Inventory and supplier management | Approved | 2026-12-08 | Single default warehouse (`MAIN`), `Supplier` (`suppliers`, `purchase_orders`, `purchase_order_items`), `Inventory` (`inventory_batches`, `inventory_batch_balances`, `inventory_stocks`, `inventory_transactions`, `goods_receipts`, `goods_receipt_items`, `inventory_reservations`, `stock_adjustments`, `stock_adjustment_items`, `product_cost_histories`), FEFO `StockAllocationService`, `GoodsReceiptService`, `StockAdjustmentService`, `InventoryQueryService`, Admin UI for inventory/suppliers/POs, `inventory-management.md`, `fefo-rules.md`, `purchase-management.md`, `stock-workflows.md` |
| 7 | Sales, order, payment and credit core | Approved | 2026-12-08 | Shared `Sales` (`SaleQuoteService`, `PlaceOnlineOrderAction`, `PlacePosOrderAction`, `OrderWorkflowCoordinator`), `Order` (`orders`, `order_items`, `order_item_allocations`, `order_status_histories`), `Payment` (`payment_methods`, `payments`, `payment_gateway_transactions`, `payment_gateway_callbacks`, `refunds`, `MomoGateway`, `ZaloPayGateway`, IPN webhook), `Credit` (`customer_credit_accounts`, `customer_debts`, `credit_transactions`, `credit_allocations`), `PaymentMethodSeeder`, Admin foundation UI (`/admin/orders`, `/admin/payments`, `/admin/credit`), `sales-architecture.md`, `order-management.md`, `payment-management.md`, `credit-management.md`, `order-state-machine.md`, `financial-workflows.md` |
| 8 | POS system implementation | Approved | 2026-12-09 | `POS` module (`PosCatalogService`, `PosCustomerService`, `PosCartService`, `PosCheckoutService`, `PosOrderHistoryService`, `PosController`, `PosOrderController`, `Routes/pos.php`), AJAX POS terminal (`/pos`), printable `@media print` receipt (`/pos/orders/{id}/receipt`), POS order history & cancellation (`/pos/orders`), `pos.discount` permission, `pos-management.md` |
| 9 | Customer e-commerce website | Approved | 2026-12-09 | `Cart` (`carts`, `cart_items`, `CartService`), `Slider` (`sliders`, `SliderService`), `Promotion` (`promotions`, `PromotionService`), `CustomerAddress` (`customer_addresses`, `CustomerAddressService`), `StorefrontSeeder`, Storefront Homepage, Catalog, Product Detail, Persistent Cart + Login Merge, Online Checkout, Customer Account & Orders, Order Tracking, `frontend-implementation.md`, `checkout-workflow.md`, `seo.md` |
| 10 | Admin management, dashboard & reporting | Approved | 2026-12-10 | `Report` module (`DashboardMetrics`, `ReportCatalog`, 16 reports, CSV export), promotions engine and admin (`promotion_targets`, `promotion_customer_groups`, `promotion_usages`), `Slider` module extended (`banners`, featured content), customer/order/price-list/settings admin completion, new permissions, `AdminRouteGuardTest`, `admin-management.md`, `dashboard.md`, `reporting.md`, `promotion-management.md` |
| 11 | External integrations & notifications | Done, pending approval | 2026-12-11 | `Notification` module (`notification_logs`, email + Zalo ZNS channels, queued jobs, admin log), real `MomoGateway`/`ZaloPayGateway`, `GatewayCallbackService` as single settlement path, `payments:*` and `notifications:*` commands, bank transfer (`bank_transactions`, CSV import, matching suggestions, confirm/reject), scheduler in `routes/console.php`, `email-integration.md`, `zalo-integration.md`, `momo-integration.md`, `zalopay-integration.md`, `bank-transfer.md`, `queue-and-scheduler.md` |

| 12 | Final QA, security, performance & deployment | Done, pending final review | 2026-12-11 | `tests/Feature/{Qa,Security,E2E,Performance}`, `SecurityHeaders` middleware, route throttles, index migration `2026_12_12_000900`, header cart badge, `qa-financial-inventory.md`, `security-audit.md`, `performance.md`, `ui-validation.md`, `database-validation.md`, `deployment.md`, `environment-configuration.md`, `backup-and-recovery.md`, `testing-guide.md`, `user-guide.md`, `admin-guide.md`, `pos-guide.md`, updated `README.md` |

## Pending phases

None. All 12 phases are delivered; the project awaits the final review.

## Phase 12 in numbers

- 31 migrations; 271 automated tests, 2,807 assertions, all passing (≈6 min on XAMPP/MariaDB); Pint clean; Larastan level 6 clean.
- New tests: Qa (financial/inventory reconciliation + 7 real multi-process races), Security regression, 21 E2E, Performance query-count guards.
- Defects fixed: 7 financial/inventory (credit left after POS credit cancel, double repayment on retry, sequence deadlock, 64-char idempotency keys, COGS on duplicate lines, lock-order deadlocks, raw 1062 on duplicate submit); security: order-tracking enumeration (High), framework advisories, POS stored XSS, missing headers, missing throttles, account enumeration, session cookie default; performance: home page 14,539 → ~90 queries, orders index; UI: horizontal overflow on 5 pages, header cart badge.

## Phase 12 remaining risks (read before going live)

1. **MySQL 8 never tested.** Everything ran on MariaDB 10.4.32.
2. **No real provider run:** MoMo/ZaloPay/Zalo/SMTP never exercised with real credentials; MoMo signature field order and Zalo ZNS specs remain UNVERIFIED.
3. **Open advisory:** `guzzlehttp/guzzle` 7.17.2 (fixed in 7.17.4) — update on a machine with a newer Composer.
4. **Default admin** `admin@taphoa.local` / `Admin@123456` is seeded: change before exposure.
5. **Functional gaps:** MoMo/ZaloPay `payUrl` is never shown to the customer (wallet payment cannot be started from the storefront); no returns workflow; failed gateway payments hold stock; `StockQuery::availability` counts expired/blocked batches; Accountant role cannot record payments/repayments; PENDING order can jump to COMPLETED; several settings/permissions are seeded but unused (`order.gateway_payment_timeout_minutes`, `shipping.pickup_enabled`, `order.return_window_days`, `order.confirm/process/ship/complete`, `credit.write_off`, `admin.assign_roles`); stock-alert screen ignores its settings; POS lacks barcode Enter handler, line discounts and tendered/change field; no UI to add packaging units; purchase order is created directly as ORDERED.
6. **Performance not fixed:** catalog price sort/filter (17.7 s for 5,000 products), cart/checkout ≈20 queries per line, 8 admin pages load every sellable unit (2.6–6.3 s with 10,000 units). Load test used a dev stack with unexplained `MissingAppKeyException` errors under concurrency (lower bounds only).
7. **UI:** product cards have no image area, no mini-cart, simpler product detail/footer than the reference (`ui-validation.md`); visual check by eye in Chrome only, no real photos.
8. **Operations:** no error-reporting service, no scheduler heartbeat, no automatic backups, no restore drill, no CSP (inline scripts), purge commands not built.
9. Docs that still disagree with the code (READY vs DELIVERED, unseeded permission codes, credit ledger types, POS cancellation, return-revenue period) — listed in the Phase 12 report.


## Phase 11 in numbers

- 30 migrations (3 framework + 68 business tables; `bank_transactions` is new beyond the 82 designed).
- 193 automated tests, 1,650 assertions, all passing; Pint clean; Larastan clean.
- New permissions: `payment.confirm_transfer`, `notification.view`, `notification.manage`.

## Phase 11 limitations (read before going live)

1. **Not verified against real providers.** The documentation sites of MoMo (TLS certificate error) and Zalo (client-rendered pages) could not be read in the build environment. ZaloPay was checked against its official docs. MoMo signature field order, MoMo `resultCode` table and acknowledgement format, Zalo ZNS endpoint/body, Zalo error codes and OAuth token refresh are **UNVERIFIED** (marked in each integration document). The ZNS `template_data` parameter names in `config/notification.php` are placeholders and must match the approved template.
2. Required before production: MoMo and ZaloPay merchant accounts, one successful sandbox transaction per gateway (checks the signatures), a verified Zalo OA with approved ZNS templates and a refresh token, SMTP, a worker and the cron entry.
3. A gateway payment that FAILS (not expires) leaves its order unpaid and holding stock; only pending payments expire. A sweep of such orders is not built.
4. No automatic bank feed (SePay/Casso/bank API): reconciliation is CSV or manual entry only; every transfer needs a human confirmation.
5. Not scheduled because the commands do not exist: guest-cart purge, idempotency-key and login-log purge, report summaries, reconciliation.
6. Gateways are hidden on checkout until configured, so with no credentials only COD, bank transfer and credit are offered.

## Decisions made in Phase 10, for confirmation

| # | Decision |
|---|---|
| 1 | **Promotion stacking (D-08):** one coupon per order; a promotion discounts only lines priced at the base retail single-unit price, so wholesale and quantity-tier lines are excluded unless the promotion has `is_stackable`; minimum order is checked on eligible lines; discount never exceeds the eligible amount; POS has manual discounts only (`pos.discount`). The seeded `CHAO2026` now rejects wholesale buyers. |
| 2 | **Financial reports need `report.financial`**, inventory reports `inventory.view`, exports additionally `report.export`; customer phone/email are masked in exports and on screen without `customer.view`. |
| 3 | `setting.manage` is granted to Super Admin only; Manager has `setting.view`. |
| 4 | Nothing financial is cached. |
| 5 | Pricing fix: a price re-set within the same second as the previous one now starts one second later (it used to violate `chk_price_list_items_3`). |

## Phase 10 limitations and open points

1. **Returns in revenue:** there are no return documents yet, so returns come from `orders.returned_amount` and reduce revenue on the original sale's `revenue_date`, not in the period of the return as `financial-calculations.md` §3 requires. Needs the returns workflow (not built in any phase so far).
2. Category sales use the product's current category (order items hold no category snapshot).
3. Promotion discount is spread over all order lines, not only eligible ones, so per-product reports are slightly diluted; a crash between reserving and attaching a promotion usage leaves it held (no expiry job); promotions can be deactivated but not deleted.
4. The "Chuyển đổi đơn vị" menu item has no route (stock conversion screens were not built) and shows disabled.
5. Report routes are authorised per report inside `ReportController`, not by route middleware (covered by tests).
6. Notification, Promotion-on-POS coupon input, shifts and the returns workflow remain unbuilt.

## Approved architectural decisions

| # | Decision | Source |
|---|---|---|
| 1 | Backend PHP + Laravel + Blade; frontend HTML/CSS/JavaScript/jQuery/AJAX; no React, Vue or Angular | Master instructions |
| 2 | Modular monolith with service layer; repositories, DTOs and actions where useful; events, listeners, jobs, policies, form requests | Master instructions |
| 3 | Database MySQL 8, InnoDB, `DECIMAL` money, foreign keys, explicit unique constraints | Master instructions; engine confirmed 2026-11-28 |
| 4 | Storefront language Vietnamese, currency VND | Confirmed 2026-11-28 |
| 5 | One store, one warehouse; RETAIL and WHOLESALE groups with manual approval; no credit limit; multiple price lists with a default per group; one shared sales/order core for online and POS; batches with expiry and FEFO; variants and dynamic attributes; cost and price history preserved | Master instructions |
| 6 | Module list, four status dimensions, debt recognised at hand-over, credit is a ledger posting and not a payment method | Phase 1 approved |
| 7 | Packaging units are independently stocked, priced, purchased and sold; stock tracked by variant, warehouse, batch and unit; explicit, recorded, reversible conversion between units; no silent conversion | Phase 2 correction |
| 8 | Whole-number quantities; positive integer conversion factors against a per-variant reconciliation basis | Phase 2 correction |
| 9 | FEFO and actual batch cost preserved; conversion preserves total batch cost; average cost informational only | Phase 2 correction |
| 10 | Database schema (82 tables) and ADR-01 to ADR-15 in `architecture.md` §17 | Phase 2 approved |
| 11 | Timestamps stored in UTC; display and business-day boundaries in `Asia/Ho_Chi_Minh` | Phase 3 instructions (replaces the local-time storage proposed in Phase 2) |

## Decisions made in Phase 3, for confirmation

- **Laravel 12** (PHP 8.2.12 installed; Laravel 13 needs PHP 8.3).
- **Module mechanism:** one registrar reads `config/modules.php`, registers a module's provider when one exists and mounts its route files. Modules have no boilerplate until they have code.
- **Foundation tables:** `settings`, `audit_logs`, `idempotency_keys`, `document_sequences`, `warehouses`, `price_lists`, `customer_groups`. `price_lists` is included because every customer group must reference a default price list.
- **Admin UI kit:** Tabler 1.x with the storefront's teal as primary colour, as proposed in Phases 1 and 2.
- **Fonts:** Be Vietnam Pro for text, Barlow Condensed for prices; self-hosted. The exact fonts of the reference theme are unknown, so this is a deliberate approximation.
- **Icons:** Tabler Icons web font in both interfaces.
- **Tests run on a MySQL-family test database**, not SQLite.
- **Store name placeholder:** "Tạp Hóa" with a generic icon as logo, until the real name and logo are provided.
- **Component previews** at `/ui-kit/storefront` and `/ui-kit/admin`, available only in local and testing environments.
- **Git repository initialised**, nothing committed.

## Decisions received after Phase 3

| Date | Decision | Effect |
|---|---|---|
| 2026-12-05 | Customers can log in with **email or phone number**. | Matches the schema: `customers.phone` and `customers.email` are both unique. |
| 2026-12-05 | A forgotten password can be recovered through **phone/Zalo or email**. | Email works with the mail setup. The phone/Zalo channel needs a message provider (Zalo ZNS or SMS), the same external dependency as D-02; until it exists only email recovery and staff-assisted reset can work. The reset-token table planned for the authentication phase must key on the identifier used (phone or email), not on email only. |

To settle before the authentication phase:

1. **How recovery works.** The owner described sending a new password. Recommendation: send a short-lived one-time code (phone/Zalo) or a reset link (email) and let the customer choose the new password. If a new password is sent instead, it should be temporary: expire quickly and force a change at next login. A permanent password sent in a message stays readable in the phone or mailbox.
2. **What is mandatory at registration:** phone, email, or at least one of them. The schema currently requires a phone number for every customer except the walk-in record.
3. **Guest checkout:** recommendation remains no.

## Open questions

**Phase 1 recommendations applied but not yet confirmed** (`database-design.md` §2): D-03 guest checkout (login by phone or email is now decided), D-04 credit by admin flag, D-05 delivery model, D-06 accrual revenue, D-07 reservation at placement with 30-minute gateway expiry, D-11 cash shifts, D-12 no supplier payables, D-13 returns. Two of these have seeded default settings (gateway timeout 30 minutes, return window 3 days) that should be reviewed.

**Design questions** (`database-design.md` §12): province/ward list or free text; document code format; customers without email; one or several categories per product; weighted-average cost inside one batch and unit; same lot code with a different expiry; partial return of a pack; who may convert stock at the till; storefront shortage in one unit.

**Needed before their phase:** D-01 MoMo/ZaloPay merchant accounts, D-02 Zalo Official Account, D-08 promotion stacking, D-14 store name and logo, D-15 reviews and wishlist, D-16 selling below a floor price.

## Known issues

1. **Development database is MariaDB 10.4, not MySQL 8.** XAMPP's "MySQL" is MariaDB. Phase 3 was validated against it; the migrations use only features both engines share. MySQL 8 must be installed and the migrations and tests re-run on it before the inventory and order phases, where locking behaviour matters.
2. **`config/auth.php` now configures `customer` and `admin` guards and password brokers** (replacing the unused default `User` model from Phase 3).
3. **The storefront and admin stylesheets include the full icon font** (about 250 KB of CSS before compression). Acceptable for now; can be reduced to the icons actually used once the screens exist.
4. **Storefront fidelity is verified only for the shared shell and components.** Header, navigation, buttons, forms, tables, alerts and footer were compared with the screenshots; product cards, hero slider and other page blocks belong to later phases. Elements the reference theme has but the project does not (language/currency switchers, vendor links, compare, app badges) are intentionally absent.
5. **No POS layout yet**; it comes with the POS phase.
6. **Composer on the machine is 2.3.10** (2022). The project was created with a current Composer run from a temporary location; the system Composer was not modified. Updating it is recommended.
7. **Mermaid diagrams in the Phase 1–2 documents were never rendered** in this environment.
8. **External dependencies:** MoMo and ZaloPay merchant accounts; a verified Zalo Official Account.

## Next phase prerequisites

1. Final review of Phase 12 and a decision on the remaining risks above; the operator checklists are in `docs/deployment.md` §11 and `docs/queue-and-scheduler.md` §3.
2. If the next phase is authentication: answer D-03 (phone as the login identifier, guest checkout) and the question about customers without email.
3. Store name and logo, if available.
4. Recommended: install MySQL 8 and update Composer.
