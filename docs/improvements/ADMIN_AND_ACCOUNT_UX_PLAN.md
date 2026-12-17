# Audit & Implementation Plan — Admin & Customer Account UX Improvements

- **Trạng thái:** Đã hoàn tất triển khai cả 2 Batch (`UX-1` Approved & `UX-2` Done — chờ nghiệm thu cuối cùng)
- **Ngày lập:** 2026-12-16
- **Database Impact:** **0 migrations** (giữ nguyên baseline **38 migrations**)
- **Baseline hiện tại (commit `72fa41b`):**
  - **Migrations:** **38** migrations
  - **Quality Gates:** Pint passed, Larastan Level 6 (**507/507 files, 0 errors**), PHPUnit (**306 passed, 0 failed**), **32 SQL Reconciler invariants**, `QueryCountTest`, `ModuleBoundaryTest`, `AdminRouteGuardTest`, `SecurityRegressionTest`.

---

## 1. Current Baseline & Codebase Audit (All 8 Items)

### Workstream A — Admin Product & Pricing UX

| # | Hạng mục | Route / Controller / Service / View hiện tại | Quyền hiện tại | Thực trạng & Khoảng trống |
|---|---|---|---|---|
| **1** | **Product List — Thumbnail & Clickable Name** | `GET /admin/products` → `ProductController::index()` → `resources/views/admin/product/index.blade.php` | `products.view` (link edit cần `products.update`) | Bảng chỉ in `<div class="fw-semibold">{{ $product->name }}</div>`, chưa hiển thị ảnh đại diện (`$product->primaryImage()` đã có sẵn trong `ProductData` nhờ eager-load `images`), tên sản phẩm chưa click được để vào trang sửa. |
| **2** | **Product List — Warehouse Stock Column** | `ProductController::index()`, `StockQuery` (`app/Modules/Inventory/Contracts/StockQuery.php`), `InventoryQueryService` | `products.view` | `ProductController` chưa inject `StockQuery`; `index.blade.php` chưa có cột tồn kho. Cần thêm phương thức batch 1 query trên `StockQuery` để hiển thị tồn kho của mọi biến thể/đơn vị theo từng sản phẩm mà không gây N+1 và không vi phạm `ModuleBoundaryTest`. |
| **3** | **Product Detail / Edit — Bulk Add Related Products** | `POST /admin/products/{productId}/related` → `ProductController::addRelatedProduct()` → `ProductCatalog::addRelatedProduct()` → `resources/views/admin/product/form.blade.php` | `products.update` | Hiện chỉ chọn được **1** sản phẩm mỗi lần (`<select name="related_product_id">`). Cần nâng cấp cho phép tìm nhanh & chọn nhiều sản phẩm cùng lúc (`related_product_ids[]`) trong 1 lần gửi, vẫn giữ tương thích ngược với `related_product_id` đơn lẻ, chặn tự liên kết và chặn trùng lặp. |
| **4** | **Pricing Setup Page — Searchable Product Dropdown** | `GET /admin/price-lists/{priceListId}` → `PriceListController::edit()` → `resources/views/admin/pricing/items.blade.php` | `pricing.view` / `pricing.manage` | Form "Thiết lập giá bán" đang dùng `<select name="product_variant_unit_id">` thuần liệt kê toàn bộ `$sellableUnits`, rất khó tìm khi có hàng trăm đơn vị sản phẩm. Cần thay bằng combobox/dropdown tìm kiếm tức thì theo tên sản phẩm, SKU, tên biến thể, đơn vị (thuần JS/jQuery, không dùng React/Vue/Angular). |
| **5** | **Product Detail / Edit — Quick Price Setup** | `GET /admin/products/{productId}/edit` → `ProductController::edit()` → `resources/views/admin/product/form.blade.php`; `PriceListDirectory` (`app/Modules/Pricing/Contracts/PriceListDirectory.php`) | Xem giá: `pricing.view`; Cập nhật giá: `pricing.manage` | Hiện phải chuyển sang `/admin/price-lists/{id}` để xem hoặc đặt giá. Cần thêm thẻ **"Thiết lập giá bán nhanh"** ngay trong trang sửa sản phẩm để xem giá hiện hành theo từng biến thể/đơn vị trên các bảng giá active và cập nhật giá ngay tại chỗ thông qua `PriceListDirectory::setPrice()` (tái sử dụng 100% logic kiểm tra, lịch sử giá và `AuditLogger`). |

### Workstream B — Admin Inventory History & Customer Account UI

| # | Hạng mục | Route / Controller / Service / View hiện tại | Quyền hiện tại | Thực trạng & Khoảng trống |
|---|---|---|---|---|
| **6** | **Inventory Transaction History — Search & Clickable References** | `GET /admin/inventory/transactions` → `InventoryController::transactions()` → `StockQuery::listTransactions()` → `resources/views/admin/inventory/transactions.blade.php` | `inventory.view` | Hiện chỉ hỗ trợ lọc query param `?variant_unit_id=` và view **không có thanh tìm kiếm/lọc**. Cột `Chứng từ / Lý do` chỉ in `<code>{{ $tx->sourceType }} #{{ $tx->sourceId }}</code>` tĩnh. Các `source_type` thực tế trong DB là `GOODS_RECEIPT`, `ORDER`, `STOCK_CONVERSION`, `STOCK_ADJUSTMENT`. |
| **7** | **Customer Account Pages — Sticky / Consistent Personal Sidebar** | `resources/views/storefront/account/{index,orders,order-show,password}.blade.php` và `wishlist/index.blade.php` | `auth:customer`, `active.account` | Hiện **chỉ có** `account/index.blade.php` hiển thị `<aside class="panel">` sidebar. Các trang `orders`, `order-show`, `password` không có sidebar nào cả, gây đứt gãy điều hướng. Cần gom thành component dùng chung `<x-storefront.account-layout>` có sidebar `position: sticky` trên desktop và thanh tab gọn trên mobile, áp dụng đồng nhất cho toàn bộ `/account*` (và hiển thị khi đã đăng nhập ở `/yeu-thich`). |
| **8** | **Customer Order Status Badges** | `storefront/account/orders.blade.php`, `account/order-show.blade.php`, `orders/track.blade.php`; Enums `OrderStatus` & `OrderPaymentStatus` (`app/Modules/Order/Enums/`) | Customer / Public tracking | Cả `OrderStatus` và `OrderPaymentStatus` **đã có sẵn `badgeVariant()`** (`success`, `danger`, `warning`, `info`, `primary`, `secondary`), nhưng 3 view phía khách hàng hiện chỉ in text thuần (`{{ $order->status->label() }}`). Cần thêm class màu badge chuẩn design tokens trong `storefront/app.css` và component `<x-storefront.status-badge>` áp dụng thống nhất. |

---

## 2. Architecture, Module Boundaries & N+1 Protection Design

### 2.1 Tuân thủ `ModuleBoundaryTest`
Theo `tests/Architecture/ModuleBoundaryTest.php`, một module chỉ được dùng module khác thông qua 4 public namespaces: **`Contracts`, `DTOs`, `Enums`, `Events`**.
- `ProductController` (module `Product`) sẽ chỉ inject:
  - `App\Modules\Inventory\Contracts\StockQuery` (public Contract)
  - `App\Modules\Pricing\Contracts\PriceListDirectory` (public Contract)
- Tuyệt đối không import `InventoryStock`, `PriceList`, `PriceListItem` hay bất kỳ Service/Model nội bộ nào của module khác vào `Product`.

### 2.2 Bảo vệ `QueryCountTest` (Zero N+1)
1. **Product List (`/admin/products`) — Cột tồn kho (+1 query cố định/trang):**
   - Thêm phương thức batch vào `StockQuery` & `InventoryQueryService`:
     ```php
     /**
      * @param  list<int>  $variantUnitIds
      * @return array<int, StockAvailabilityData>
      */
     public function stockSummaryByUnits(array $variantUnitIds): array;
     ```
   - Thực thi đúng **1 câu SQL**: `InventoryStock::query()->where('warehouse_id', $warehouseId)->whereIn('product_variant_unit_id', $variantUnitIds)->get()` và key theo `product_variant_unit_id`.
   - Tại `ProductController::index()`: gom toàn bộ `unit->id` của tối đa 20 sản phẩm trên trang hiện tại → gọi `stockSummaryByUnits($unitIds)` **1 lần duy nhất**.
   - Ảnh thumbnail sản phẩm đọc trực tiếp từ `$product->primaryImage()` đã eager-load sẵn → **0 query phát sinh**.
2. **Product Edit (`/admin/products/{id}/edit`) — Quick Price Setup (+2 query cố định khi có `pricing.view`):**
   - Thêm phương thức batch vào `PriceListDirectory` & `PriceListService`:
     ```php
     /**
      * @param  list<int>  $variantUnitIds
      * @return array<int, list<PriceListItemData>>
      */
     public function listCurrentItemsForUnits(array $variantUnitIds): array;
     ```
   - Thực thi đúng **1 câu SQL** lấy toàn bộ dòng giá hiện hành của tất cả các đơn vị thuộc sản phẩm này trên các bảng giá active (kèm 1 query `listActive()`).
3. **Inventory Transactions (`/admin/inventory/transactions`) — Lọc bằng SQL:**
   - Mở rộng `StockQuery::listTransactions(...)` với tham số tùy chọn ở cuối (giữ 100% tương thích ngược):
     ```php
     public function listTransactions(
         ?int $variantUnitId = null,
         int $limit = 100,
         ?string $search = null,
         ?string $dateFrom = null,
         ?string $dateTo = null,
     ): array;
     ```
   - Lọc theo tên sản phẩm / SKU ngay trong SQL (`whereIn('product_variant_unit_id', ...)` với subquery tìm trên `product_variant_units` + `product_variants` + `products`).
   - Lọc theo ngày `dateFrom` / `dateTo` chuyển đổi ranh giới ngày giờ địa phương (`Asia/Ho_Chi_Minh`) sang UTC bằng `BusinessTime::localDayRange()` trước khi so sánh `occurred_at`.
4. **Customer Account Sidebar (`/account*`):**
   - Component `<x-storefront.account-layout>` sử dụng `$customer` truyền từ controller (hoặc fallback `auth('customer')->user()`), không phát sinh thêm query lặp.

---

## 3. Proposed 2-Batch Implementation Plan (0 Migrations)

### Batch UX-1: Workstream A — Admin Product & Pricing UX
- **Database:** 0 migrations (giữ nguyên **38** migrations).
- **Phạm vi chi tiết:**
  1. **Product List (`/admin/products`):**
     - Thêm `StockQuery::stockSummaryByUnits(array $variantUnitIds)` trong `StockQuery` & `InventoryQueryService`.
     - Inject `StockQuery` vào `ProductController::index()` và truyền `$stocksByUnit`.
     - Cập nhật `resources/views/admin/product/index.blade.php`:
       - Hiển thị thumbnail `40×40` (`object-fit: cover`, đọc từ `media_disk`, fallback icon `ti-package`) ngay trước tên sản phẩm.
       - Tên sản phẩm là link click trực tiếp tới `route('admin.products.edit', $product->id)` (khi user có quyền `products.update`, hiển thị text thường nếu chỉ có `products.view`).
       - Thêm cột **Tồn kho** hiển thị gọn tồn kho từng đơn vị bán của sản phẩm (ví dụ `Thùng 24: 2`, `Lon: 50`; hiển thị badge `Hết hàng (0)` khi tất cả = 0; hiển thị phụ chú `Giữ chỗ: X` nếu `reservedQuantity > 0`).
  2. **Bulk Add Related Products (`/admin/products/{id}/edit`):**
     - Thêm `ProductCatalog::addRelatedProducts(int $productId, array $relatedProductIds): int` trong `ProductCatalog` & `ProductService` (transactional, từ chối tự liên kết `product_id === related_product_id`, bỏ qua ID đã liên kết thay vì báo lỗi trùng giữa chừng khi chọn hàng loạt, gán `sort_order` tăng dần, ghi `AuditLogger`).
     - Cập nhật `ProductController::addRelatedProduct()` chấp nhận cả `related_product_ids[]` (mảng nhiều ID) lẫn `related_product_id` đơn lẻ (tương thích ngược 100% với test Batch 3).
     - Nâng cấp mục **Sản phẩm liên quan** trong `resources/views/admin/product/form.blade.php`: thêm ô lọc tìm nhanh sản phẩm ứng viên + danh sách checkbox chọn nhiều sản phẩm cùng lúc (có đếm số lượng đã chọn + nút chọn/bỏ chọn) → submit 1 lần thêm toàn bộ.
  3. **Searchable Product Dropdown trên trang Thiết lập giá (`/admin/price-lists/{priceListId}`):**
     - Nâng cấp `resources/views/admin/pricing/items.blade.php`: thay `<select>` tĩnh bằng searchable combobox thuần JS (ô nhập từ khóa lọc realtime theo tên sản phẩm / biến thể / đơn vị / SKU, dropdown hiển thị rõ tên + biến thể + đơn vị + mã SKU, hỗ trợ phím `↑`/`↓`/`Enter`/`Esc`, click chọn & nút xóa chọn, lưu vào `<input type="hidden" name="product_variant_unit_id">` có khôi phục `old('product_variant_unit_id')`).
  4. **Quick Price Setup ngay trong Product Detail / Edit (`/admin/products/{id}/edit`):**
     - Thêm `PriceListDirectory::listCurrentItemsForUnits(array $variantUnitIds)` trong `PriceListDirectory` & `PriceListService`.
     - Thêm route `POST /admin/products/{productId}/quick-price` (`admin.products.quick-price`, guarded by `auth:admin`, `active.account`, `permission:pricing.manage`) trong `app/Modules/Product/Routes/admin.php`.
     - Thêm `ProductController::quickSetPrice()`: validate `price_list_id`, `product_variant_unit_id` (xác minh đơn vị thực sự thuộc `$productId`), `min_quantity` (mặc định `1`), `price` (`>= 0`), `change_reason` → gọi `$this->priceLists->setPrice(...)` (tái sử dụng trọn vẹn validation, lịch sử giá, `AuditLogger`).
     - Render thẻ **"Thiết lập giá bán nhanh"** trong `resources/views/admin/product/form.blade.php`: chỉ hiện khi user có `pricing.view`; bảng hiển thị giá hiện tại của từng biến thể/đơn vị theo từng bảng giá active; form lưu giá nhanh chỉ hiện khi user có `pricing.manage`.
  5. **Tests (Batch UX-1):**
     - `AdminProductAndPricingUxTest`: kiểm tra thumbnail + clickable name + batched stock column trên `/admin/products`; bulk add nhiều sản phẩm liên quan (chống self-ref, chống duplicate); searchable pricing dropdown render đúng; quick price setup trên trang sản phẩm (cập nhật giá thành công với `pricing.manage`, `403` khi thiếu `pricing.manage`, chặn `variant_unit_id` thuộc sản phẩm khác, ghi `audit_logs`); xác nhận `QueryCountTest`, `ModuleBoundaryTest`, `AdminRouteGuardTest` xanh.

---

### Batch UX-2: Workstream B — Inventory History Search/Links & Customer Account UI
- **Database:** 0 migrations (giữ nguyên **38** migrations).
- **Phạm vi chi tiết:**
  1. **Inventory Transaction History (`/admin/inventory/transactions`):**
     - Mở rộng `StockQuery::listTransactions()` & `InventoryQueryService::listTransactions()` hỗ trợ lọc `search` (tên sản phẩm / SKU), `dateFrom`, `dateTo` (dùng `BusinessTime::localDayRange()`).
     - Cập nhật `InventoryController::transactions()` đọc query params `q`, `date_from`, `date_to`, `variant_unit_id` và truyền lại vào view.
     - Cập nhật `resources/views/admin/inventory/transactions.blade.php`:
       - Thêm thanh bộ lọc: ô tìm theo tên sản phẩm / SKU, chọn `Từ ngày`, `Đến ngày`, nút `Lọc` và `Xóa lọc`.
       - Cột **Chứng từ / Lý do**: biến mã chứng từ thành link điều hướng trực tiếp kèm kiểm tra quyền:
         - `GOODS_RECEIPT` → `route('admin.goods-receipts.show', $tx->sourceId)` (khi có `inventory.view`)
         - `ORDER` → `route('admin.orders.show', $tx->sourceId)` (khi có `order.view`)
         - `STOCK_CONVERSION` → `route('admin.stock-conversions.show', $tx->sourceId)` (khi có `inventory.convert`)
         - `STOCK_ADJUSTMENT` → link về `route('admin.stock-adjustments.index')` (khi có `inventory.view`) hoặc hiển thị `<code>` khi thiếu quyền.
  2. **Customer Account Sticky / Consistent Sidebar (`/account*`):**
     - Tạo component `resources/views/components/storefront/account-layout.blade.php`:
       - Sidebar cá nhân gồm: tên khách hàng, mã KH, badge nhóm khách hàng, và menu 5 mục có highlight mục đang chọn (`Thông tin & Địa chỉ`, `Đơn hàng của tôi`, `Sản phẩm yêu thích`, `Đổi mật khẩu`, `Đăng xuất`).
       - Desktop (`>= 901px`): `.account-sidebar { position: sticky; top: 24px; align-self: start; }` cố định khi cuộn trang.
       - Mobile (`<= 900px`): chuyển thành khối điều hướng ngang gọn gàng phía trên nội dung.
     - Áp dụng đồng nhất cho `account/index.blade.php`, `account/orders.blade.php`, `account/order-show.blade.php`, `account/password.blade.php`, và hiển thị kèm sidebar trên `wishlist/index.blade.php` khi khách đã đăng nhập (`auth('customer')->check()`).
  3. **Color-Coded Order & Payment Status Badges:**
     - Bổ sung CSS tokens & classes trong `resources/css/storefront/app.css`: `.badge--warning` (hổ phách/vàng — Chờ xác nhận / Chưa thanh toán), `.badge--info` (xanh dương/teal — Đã xác nhận / Đang xử lý / Đang giao), `.badge--primary` (xanh đậm chủ đạo — Đang giao hàng), `.badge--success` (xanh lá — Hoàn tất / Đã giao / Đã thanh toán), `.badge--danger-soft` (đỏ — Đã hủy / Thất bại), `.badge--muted` (xám — Đã hoàn tiền).
     - Tạo component `resources/views/components/storefront/status-badge.blade.php` ánh xạ trực tiếp từ `$enum->badgeVariant()` & `$enum->label()`.
     - Áp dụng thống nhất trên:
       - `resources/views/storefront/account/orders.blade.php` (Trạng thái đơn & Thanh toán)
       - `resources/views/storefront/account/order-show.blade.php` (Header trạng thái đơn, thanh toán & bảng lịch sử thanh toán)
       - `resources/views/storefront/orders/track.blade.php` (Trạng thái đơn, thanh toán & timeline tiến trình)
  4. **Tests (Batch UX-2):**
     - `InventoryHistoryAndAccountUxTest`: kiểm tra lọc lịch sử kho theo tên sản phẩm / SKU và theo khoảng ngày; kiểm tra link điều hướng `GOODS_RECEIPT` / `ORDER` / `STOCK_CONVERSION` xuất hiện đúng theo quyền (ẩn link khi thiếu quyền); kiểm tra sidebar cá nhân hiển thị đầy đủ trên cả 4 trang `/account`, `/account/orders`, `/account/orders/{id}`, `/account/password` và `/yeu-thich` (khi đã login); kiểm tra color-coded status badges render đúng class màu tương ứng cho từng trạng thái trên Orders, Order Detail và Order Tracking.

---

## 4. Risks, Permission Checks & Acceptance Criteria

### 4.1 Rủi ro & Kiểm soát
| Rủi ro | Mức độ | Biện pháp kiểm soát |
|---|---|---|
| Cột tồn kho trên `/admin/products` làm tăng số query vượt ngưỡng `QueryCountTest` | Trung bình | Dùng 1 câu SQL batch duy nhất `StockQuery::stockSummaryByUnits($allUnitIds)` cho cả trang 20 sản phẩm (+1 query cố định). |
| Quick Price Setup trên `/admin/products/{id}/edit` bị nhân viên không có `pricing.manage` gọi trực tiếp | Trung bình | Guard route `POST /admin/products/{productId}/quick-price` bằng `middleware('permission:pricing.manage')` (được `AdminRouteGuardTest` tự động kiểm chứng) + ẩn form nếu thiếu quyền + xác minh `product_variant_unit_id` thuộc đúng `$productId`. |
| Vi phạm `ModuleBoundaryTest` giữa `Product`, `Inventory`, `Pricing` | Thấp | Chỉ inject `StockQuery` và `PriceListDirectory` qua `Contracts` namespace; không import Model/Service nội bộ của module khác. |
| Lọc ngày trên `/admin/inventory/transactions` lệch múi giờ UTC vs `Asia/Ho_Chi_Minh` | Thấp | Dùng `BusinessTime::localDayRange()` chuyển ngày địa phương sang khoảng UTC chuẩn giống `Report` module. |
| Thay đổi form Related Products làm hỏng test Batch 3 (`Batch3ProductImagesAndRelatedProductsTest`) | Thấp | `addRelatedProduct()` hỗ trợ cả `related_product_ids[]` lẫn `related_product_id` đơn lẻ. |

### 4.2 Ma trận Phân quyền (RBAC)
- `GET /admin/products`: `products.view` (tên sản phẩm chỉ click được nếu có `products.update`)
- `POST /admin/products/{id}/related`: `products.update`
- `POST /admin/products/{id}/quick-price`: `pricing.manage` *(khối xem giá trên form cần `pricing.view`)*
- `GET /admin/price-lists/{id}`: `pricing.view` (lưu giá cần `pricing.manage`)
- `GET /admin/inventory/transactions`: `inventory.view` (link chứng từ kiểm tra riêng từng quyền: `inventory.view`, `order.view`, `inventory.convert`)
- `/account*`: `auth:customer`, `active.account`

### 4.3 Acceptance Criteria (Điều kiện nghiệm thu)
- [x] **0 migrations mới** (giữ nguyên **38 migrations**).
- [x] **Batch UX-1:**
  - `/admin/products` hiển thị ảnh đại diện trước tên sản phẩm, tên sản phẩm click vào được trang chi tiết/sửa, có cột **Tồn kho** batch-loaded không N+1.
  - `/admin/products/{id}/edit` cho phép chọn & thêm nhiều sản phẩm liên quan cùng lúc (chống self-ref, chống trùng).
  - `/admin/price-lists/{id}` có dropdown tìm kiếm sản phẩm/SKU/biến thể/đơn vị mượt mà (thuần JS, không framework).
  - `/admin/products/{id}/edit` cho phép xem & thiết lập giá nhanh theo từng bảng giá/đơn vị (đúng quyền `pricing.view` / `pricing.manage`, tái sử dụng `PriceListDirectory::setPrice()` & `AuditLogger`).
- [x] **Batch UX-2:**
  - `/admin/inventory/transactions` có bộ lọc tìm theo tên sản phẩm/SKU và khoảng ngày giao dịch; cột `Chứng từ / Lý do` có link click tới chi tiết Phiếu nhập kho, Đơn hàng, Chuyển đổi đơn vị theo đúng quyền.
  - Sidebar tài khoản khách hàng cố định (`sticky` desktop, responsive mobile) và hiển thị đồng nhất trên mọi trang `/account*` (+ `/yeu-thich` khi đã đăng nhập).
  - Badge trạng thái đơn hàng & thanh toán có phân màu rõ ràng trên Lịch sử đơn hàng, Chi tiết đơn hàng và Tra cứu đơn hàng.
- [x] **Global Quality Gates (cả 2 batch):**
  - `npm run build` sạch; Pint passed; Larastan Level 6 (507/507 files, 0 errors); toàn bộ PHPUnit suite PASS (312 passed, 0 failed; `QueryCountTest`, `ModuleBoundaryTest`, `AdminRouteGuardTest`, `FinancialReconciliationTest` 32 invariants, `SecurityRegressionTest`, và các test mới cho UX-1 & UX-2).
