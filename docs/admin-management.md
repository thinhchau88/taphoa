# Admin Management (Phase 10)

Back-office navigation, RBAC mapping and the management screens completed in Phase 10: customers, orders, price lists, customer groups and settings. The dashboard and reports are in [dashboard.md](dashboard.md) and [reporting.md](reporting.md); promotions in [promotion-management.md](promotion-management.md).

## 1. Navigation

Declared in `config/navigation.php` (`admin`). An item is hidden when the signed-in admin lacks its `permission`; hiding is cosmetic, every route is also protected by `permission:` middleware.

| Group | Item | Route | Permission to see it |
|---|---|---|---|
| Tổng quan | Bảng điều khiển | `admin.dashboard` | any signed-in admin |
| | Bán tại quầy (POS) | `pos.index` | `pos.sell` |
| Bán hàng | Đơn hàng | `admin.orders.index` | `order.view` |
| | Khách hàng | `admin.customers.index` | `customer.view` |
| | Nhóm khách hàng | `admin.customer-groups.index` | `customer.view` |
| | Bảng giá | `admin.price-lists.index` | `pricing.view` |
| | Khuyến mãi | `admin.promotions.index` | `promotion.view` |
| Hàng hóa | Danh mục / Thương hiệu / Sản phẩm / Thuộc tính | `admin.categories.*`, `admin.brands.*`, `admin.products.*`, `admin.attributes.*` | `category.view`, `brand.view`, `products.view` |
| Kho & mua hàng | Tồn kho, Lô hàng & HSD, Lịch sử kho, Cảnh báo kho | `admin.inventory.*` | `inventory.view` |
| | Nhập hàng / Điều chỉnh kho / Chuyển đổi đơn vị | `admin.goods-receipts.*`, `admin.stock-adjustments.*`, `admin.stock-conversions.index` | `inventory.receipt.create`, `inventory.adjust.create`, `inventory.convert` |
| | Nhà cung cấp, Đơn mua hàng | `admin.suppliers.*`, `admin.purchase-orders.*` | `purchase.view` |
| Tài chính | Thanh toán | `admin.payments.index` | `payment.view` |
| | Công nợ khách hàng | `admin.credit.index` | `credit.view` |
| | Báo cáo | `admin.reports.index` | `report.view` |
| Nội dung & hệ thống | Slider & banner | `admin.sliders.index` | `slider.view` |
| | Nhân viên | `admin.admins.index` | `admin.view` |
| | Vai trò & phân quyền | `admin.roles.index` | `role.view` |
| | Cài đặt | `admin.settings.index` | `setting.view` |

`admin.stock-conversions.index` has no route yet (inventory conversion screen is not built); the menu item renders disabled until it exists.

### Default role grants (seeded)

| Role | Management permissions |
|---|---|
| SUPER_ADMIN | everything (gate bypass) |
| MANAGER | customers, catalogue, pricing, promotions, inventory, orders, payments, credit, POS, reports (+ export, financial), slider management, `setting.view` |
| CASHIER | `customer.view`, `products.view`, `order.view`, `payment.view`, `pos.sell` |
| WAREHOUSE | product view, inventory and purchasing |
| ACCOUNTANT | `customer.view`, order/payment/credit view, `credit.manage`, reports (+ export, financial) |

`setting.manage` is granted to SUPER_ADMIN only by default; assign it to a custom role to let others edit settings.

## 2. Customers (`/admin/customers`)

- **List:** paginated (20). Search `q` matches name (accent-folded), phone, email, customer code, saved addresses (`customer_addresses`) and the delivery address snapshot of the customer's orders. Filters: customer group, status. The walk-in customer is excluded.
- **Detail:** profile and lock/unlock (`customer.update`); **order statistics** (total / completed / in progress / cancelled); **total purchased** = Σ(`grand_total` − `returned_amount`) of `COMPLETED` orders (cancelled and open orders excluded, never read from current prices); recent orders; **payment history** (shown with `payment.view`); **debt history** = credit ledger, balance and link to the credit page (shown with `credit.view`); **group change history** and the change form (`customer.change_group`, reason mandatory, audited).
- Data comes from `CustomerDirectory::paginate`, `OrderDirectory::customerStats`, `PaymentProcessor::listPayments(customer_id)` and `CreditLedger`, so no module reads another module's tables.

## 3. Orders (`/admin/orders`)

- One list with tabs: **Tất cả**, **Online**, **POS**, **Đơn đã hủy**. Filters: search (order code, customer name, phone), source (channel), status, payment status, date range (shop-time dates converted with `BusinessTime::utcRangeForDates`). Paginated (20); invalid filter values are rejected (422/redirect with errors).
- The cancelled tab adds the cancellation reason, actor and time (from the status history).
- Detail, status transition (`orders.update`), manual payment (`payment.record`) and cancellation (`order.cancel`, reason required) keep the Phase 7 state machine and inventory/refund effects.

## 4. Customer groups and price lists

- **Customer groups (`/admin/customer-groups`):** list with default price list; `customers.manage` can create groups and change a group's name and **default price list** inline.
- **Price lists (`/admin/price-lists`):** create/update with validity period (entered in shop time, stored UTC, end must be after start) and active flag; the base list is always active.
- **Price list detail:** current price rows with quantity tiers; add/replace a price per unit and tier (`pricing.manage`); tier monotonicity and overlap rules are enforced by `PricingService`; **price history** per unit via the "Lịch sử" link (`?unit=ID`), showing every superseded row with reason.

## 5. Settings (`/admin/settings`)

Lists editable settings grouped (store, order, shipping, inventory, receipt) with type-specific inputs. `setting.manage` is required to save. Encrypted and JSON settings are never listed or changed here. Values are validated by type (INT digits, DECIMAL ≤ 2 decimals, BOOL), saved in one transaction, written to `audit_logs` (`setting.updated`, old/new, actor) and the settings cache is flushed.

## 6. Tests

`tests/Feature/AdminManagement`: RBAC (guest redirect, cashier/accountant/manager/super admin, hidden menu), customer search/filter/statistics/group change, order filters/date range/cancellation/pagination, price list validity and tiers/history, group default price list, settings update + audit + encrypted protection.

## Content management (Slider, Banner, Featured)

Menu **Slider & banner** (`/admin/sliders`) has three tabs: Slider, Banner, Nổi bật.

**Routes.** Sliders `admin.sliders.*`, banners `admin.banners.*` (index, create, store, edit, update, destroy), featured content `admin.featured.index`, `admin.featured.categories` (PUT), `admin.featured.products` (PUT).

**RBAC.** `slider.view` opens the screens; `slider.manage` is required for every change.

**Storefront display rule.** An item is shown when `is_active` is true, `starts_at` is empty or not later than now, and `ends_at` is empty or not earlier than now. Order is `sort_order`, then `id`. Banner positions: `HOME_TILE` (up to 3 tiles) and `HOME_WIDE` (1).

**Images and links.** Upload accepts JPG, PNG, WEBP up to 3 MB on the public media disk; the old file is deleted when replaced or when the item is deleted. A link must be a `/relative` path or `http(s)://`; `javascript:`, `data:`, `//host` and other schemes are rejected.

**Dates.** Entered in shop time (Asia/Ho_Chi_Minh), stored in UTC through `BusinessTime::fromDisplay`.

**Featured content.** Featured categories appear on the homepage in `featured_sort_order`; if none is chosen the homepage falls back to top-level categories. Featured products sort before the others by `featured_sort_order`. Only the featured flag and order are changed (`setFeatured()`), never the other product or category fields.

**Audit.** Every create, update and delete is logged (`slider.*`, `banner.*`, `category.featured_changed`, `product.featured_changed`). No caching is used for this content.
