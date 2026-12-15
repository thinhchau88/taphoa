# Audit & Implementation Plan — Category Management, Storefront Category Pages & Goods Receipt Enhancements

- **Trạng thái:** Đã hoàn tất triển khai cả 2 Batch (`CG-1` Approved & `CG-2` Done — chờ nghiệm thu cuối cùng)
- **Ngày lập:** 2026-12-13
- **Baseline thực tế của repository (commit `6378d0d`):**
  - **Migrations:** **36** migrations *(lưu ý: sau mốc 35 của Stock Conversion, đã có thêm migration #36 `2026_12_13_000950_create_category_attributes_table.php` cho tính năng Category-Scoped Attributes)*.
  - **Quality Gates:** Pint passed, Larastan Level 6 (0 errors), PHPUnit (0 failed), **32 SQL Reconciler invariants**, `QueryCountTest`, `ModuleBoundaryTest`, `AdminRouteGuardTest`.

---

## 1. Root Cause Analysis — Lỗi trang Quản lý Danh mục (`/admin/categories`)

### 1.1 Nguyên nhân gốc (HTTP 500)
Tại `resources/views/admin/category/index.blade.php` **dòng 32**:
```blade
<td>{{ $category->sort_order }}</td>
```
- `CategoryController::index()` truyền vào view danh sách `list<CategoryData>` (`App\Modules\Category\DTOs\CategoryData`).
- `CategoryData` là `final readonly class` sử dụng quy ước camelCase: thuộc tính khai báo ở dòng 19 là **`public int $sortOrder`**, **KHÔNG** phải `$sort_order`.
- Khi có ít nhất 1 danh mục trong DB, Blade truy cập `$category->sort_order` trên DTO `CategoryData` → PHP 8.2 ném ngoại lệ:
  > `ErrorException: Undefined property: App\Modules\Category\DTOs\CategoryData::$sort_order` (**HTTP 500**).

### 1.2 Các khiếm khuyết media phụ phát hiện cùng lúc trong module `Category`
1. **Hardcode disk `'public'`:** `CategoryController::store()` và `update()` đang gọi `$request->file('image')->store('categories', 'public')` thay vì `config('filesystems.media_disk', 'public')` (không đồng bộ với storefront đang đọc qua `config('filesystems.media_disk', 'public')` và kế hoạch mở rộng S3).
2. **Chưa hỗ trợ xóa/thay thế ảnh an toàn:** `CategoryService::update()` chỉ ghi đè `image_path` khi có file mới (`if (! empty($attributes['image_path']))`), chưa có cờ xóa ảnh (`remove_image` / `remove_banner`) và chưa dọn dẹp file cũ trên storage (reference-safe cleanup).
3. **Thiếu cột `banner_path`:** Bảng `categories` hiện chỉ có 1 cột ảnh (`image_path` — đóng vai trò ảnh thumbnail), chưa có cột riêng cho **Banner** trang danh mục.

---

## 2. Current Schema & Codebase Audit

### 2.1 Workstream A — Category Management & Storefront

| Thành phần | File hiện tại | Thực trạng kiểm tra | Khoảng trống cần bổ sung |
|---|---|---|---|
| **DB `categories`** | `database/migrations/2026_12_07_000210_create_categories_table.php` | Đã có `name`, `slug`, `description` (`TEXT` nullable), `image_path` (`VARCHAR(255)` nullable), `depth`, `path`, `sort_order`, `is_active`, `is_featured`, `featured_sort_order`, `meta_title`, `meta_description`, `softDeletes`. | Thiếu cột `banner_path` (`VARCHAR(255)` nullable). |
| **Model & DTO** | `Category.php`, `CategoryData.php` | Đã có `description`, `imagePath`. | Thêm `banner_path` / `bannerPath`. |
| **Admin Routes** | `app/Modules/Category/Routes/admin.php` | Đã guard chuẩn `auth:admin`, `active.account`, `permission:category.view` / `category.manage`. | Giữ nguyên route structure. |
| **Admin Controller & Requests** | `CategoryController.php`, `StoreCategoryRequest.php`, `UpdateCategoryRequest.php` | Đã có upload `image`, `description`. Hardcode disk `'public'`; chưa có validate `banner`, `remove_image`, `remove_banner`. | Dùng `config('filesystems.media_disk', 'public')`; validate `image` & `banner` (`image`, `mimes:jpg,jpeg,png,webp`, max 4MB); hỗ trợ `remove_image` / `remove_banner`. |
| **Admin Views** | `resources/views/admin/category/index.blade.php`, `form.blade.php` | `index.blade.php:32` lỗi `$category->sort_order` (500). `form.blade.php` chưa có preview ảnh trực tiếp (`FileReader`), chưa có nút xóa ảnh hiện có, chưa có input upload Banner. | Sửa `$category->sortOrder`; hiển thị thumbnail nhỏ trên bảng index; nâng cấp `form.blade.php` với 2 khu vực media rõ ràng (**Thumbnail** & **Banner**) có live preview + nút xóa. |
| **Storefront Routes** | `app/Modules/Sales/Routes/storefront.php` | Có `/san-pham`, `/san-pham/{slug}`, `/khuyen-mai`. **Chưa có route riêng `/danh-muc/{slug}`**. | Thêm `GET /danh-muc/{slug}` (`categories.show`) → `CatalogController::category(string $slug)`. |
| **Storefront Catalog Service** | `StorefrontCatalogService.php`, `ProductService.php` | `ProductService::applyFilters()` **đã tự động gọi `CategoryCatalog::selfAndDescendantIds($categoryId)`**; `StorefrontCatalogService::cards()` đã batch `sellableAvailabilityMany()` và `productDiscounts->resolveMany()`. | Tái sử dụng trực tiếp `StorefrontCatalogQuery::filterCatalog(['category_id' => $category->id, ...])` → đảm bảo 0 N+1 và tuân thủ `QueryCountTest`. |
| **Homepage Category Strip** | `resources/views/storefront/home.blade.php` (dòng 137–160) | Đã render `$cat->imagePath` nhưng link đang trỏ sang `route('products.index', ['category_id' => $cat->id])` thay vì trang danh mục riêng, và kích thước/style tile cần tối ưu hiển thị thumbnail rõ nét + fallback đẹp khi chưa có ảnh. | Trỏ link sang `route('categories.show', $cat->slug)`; tinh chỉnh CSS thumbnail (aspect-ratio chuẩn, `object-fit: cover`, fallback icon/chữ cái đầu khi thiếu thumbnail). |

### 2.2 Workstream B — Goods Receipt (Nhập kho) Enhancements

| Thành phần | File hiện tại | Thực trạng kiểm tra | Khoảng trống cần bổ sung |
|---|---|---|---|
| **DB `goods_receipts`** | `database/migrations/2026_12_08_000410_create_inventory_tables.php` (dòng 150–184) | Đã có `code`, `type`, `supplier_id`, `purchase_order_id`, `warehouse_id`, `status`, `received_at`, `supplier_invoice_no`, `subtotal_amount`, `discount_amount`, `total_amount`, `note`, **`created_by_admin_id`**, **`posted_by_admin_id`**, **`posted_at`**. | Bảng `goods_receipts` đã đầy đủ cột kế toán & người lập/duyệt; **KHÔNG cần sửa bảng `goods_receipts`**. |
| **DB `goods_receipt_items`** | `database/migrations/2026_12_08_000410_create_inventory_tables.php` (dòng 186–224) | Đã lưu đầy đủ `product_variant_id`, `product_variant_unit_id`, `unit_name`, `conversion_factor`, `quantity`, `basis_quantity`, `unit_cost`, `line_total`, `batch_code`, `manufactured_on`, `expires_on`, `inventory_batch_id`, `inventory_batch_balance_id`. | Đã đầy đủ; **KHÔNG cần sửa**. |
| **DB `goods_receipt_images`** | *(chưa tồn tại)* | Chưa có bảng lưu ảnh xác nhận nhập kho. | Cần 1 additive migration tạo bảng `goods_receipt_images`. |
| **Admin Routes** | `app/Modules/Inventory/Routes/admin.php` (dòng 28–38) | Chỉ có `GET goods-receipts` (`inventory.view`), `GET goods-receipts/create` (`inventory.receipt.create`), `POST goods-receipts` (`inventory.receipt.post`). **Chưa có route `show` và route upload ảnh bổ sung**. | Thêm `GET goods-receipts/{receiptId}` (`permission:inventory.view`, name `goods-receipts.show`) và `POST goods-receipts/{receiptId}/images` (`permission:inventory.receipt.create`, name `goods-receipts.images.store`). |
| **DTO & Service** | `GoodsReceiptData.php`, `GoodsReceiptPort.php`, `GoodsReceiptService.php` | `GoodsReceiptService::createAndPostReceipt()` **đã hỗ trợ mảng nhiều dòng `items`** (khóa `InventoryStock` theo `variant_unit_id ASC` chống deadlock, tạo/cập nhật lô FEFO, ghi `InventoryTransaction`, `ProductCostHistory`, `AuditLogger`). Tuy nhiên `GoodsReceiptData` chưa trả về `supplierName`, `supplierInvoiceNo`, `createdByAdminName`, `postedByAdminName`, `postedAt`, `items`, `images`. | Tạo `GoodsReceiptDetailData`, `GoodsReceiptItemData`, `GoodsReceiptImageData` (và bổ sung thông tin tóm tắt `itemCount`, `imageCount`, `createdByAdminName`, `supplierName` vào `GoodsReceiptData` hoặc giữ tương thích ngược 100%); bổ sung `attachImages()` / `findReceiptDetail()` trong `GoodsReceiptPort` & `GoodsReceiptService`. |
| **Admin Views** | `receipts/index.blade.php`, `receipts/create.blade.php` | `index.blade.php` chưa có cột Người nhập, Số dòng/ảnh, và nút Xem chi tiết. `create.blade.php` chỉ render **1 dòng tĩnh** khi không nhập từ PO, **chưa có nút Thêm/Xóa dòng**, chưa có ô tìm kiếm chọn sản phẩm/biến thể/đơn vị, chưa có thành tiền từng dòng & tổng cộng realtime, chưa có upload nhiều ảnh xác nhận. **Chưa có `show.blade.php`**. | Nâng cấp `index.blade.php`; nâng cấp toàn diện `create.blade.php` (multi-row dynamic UI + bộ lọc tìm nhanh sản phẩm/SKU/đơn vị + tính tổng live + upload nhiều ảnh có preview); tạo mới `show.blade.php` (chi tiết đầy đủ + gallery/lightbox ảnh xác nhận). |

---

## 3. Proposed Database Impact (Zero Destructive Changes)

Tổng số migration sẽ tăng từ **36 → 38** (mỗi batch đúng **1 additive migration**):

### 3.1 Migration #37 (Batch CG-1): `add_banner_path_to_categories_table`
- **Thao tác:** `ALTER TABLE categories ADD COLUMN banner_path VARCHAR(255) NULL AFTER image_path`.
- **Rollback (`down()`):** `dropColumn('banner_path')`.
- **An toàn dữ liệu:** 100% backward-compatible; dữ liệu `image_path` (thumbnail) và `description` hiện có giữ nguyên không đổi.

### 3.2 Migration #38 (Batch CG-2): `create_goods_receipt_images_table`
```sql
goods_receipt_images
├── id                    BIGINT UNSIGNED PK AUTO_INCREMENT
├── goods_receipt_id      BIGINT UNSIGNED NOT NULL   -- FK -> goods_receipts(id) ON DELETE CASCADE
├── path                  VARCHAR(255) NOT NULL
├── original_name         VARCHAR(255) NULL
├── caption               VARCHAR(255) NULL
├── sort_order            INT UNSIGNED NOT NULL DEFAULT 0
├── uploaded_by_admin_id  BIGINT UNSIGNED NULL       -- FK -> admins(id) ON DELETE SET NULL
├── created_at            DATETIME NOT NULL
└── updated_at            DATETIME NOT NULL
```
- **Indexes:** `idx_goods_receipt_images_receipt_sort (goods_receipt_id, sort_order, id)`.
- **Rollback (`down()`):** `Schema::dropIfExists('goods_receipt_images')`.
- **Tính toàn vẹn kế toán (Append-Only):**
  - Bảng `goods_receipts`, `goods_receipt_items`, `inventory_batches`, `inventory_batch_balances`, `inventory_transactions` **không thay đổi bất kỳ cột nào**.
  - Ảnh xác nhận được lưu ở bảng phụ `goods_receipt_images`; việc đính kèm ảnh (lúc lập phiếu hoặc bổ sung sau khi đã hạch toán) không bao giờ chỉnh sửa số lượng, giá vốn hay dòng giao dịch kho.
  - **32 SQL Reconciler invariants** được bảo toàn tuyệt đối.

---

## 4. Proposed 2-Batch Implementation Plan

### Batch CG-1: Category Bug Fix, Admin Media/Description, Storefront Category Page & Homepage Thumbnails
- **Migration:** +1 (`36 → 37`: `add_banner_path_to_categories_table`).
- **Phạm vi chi tiết:**
  1. **Sửa lỗi `/admin/categories` (HTTP 500):**
     - Sửa `$category->sort_order` → `$category->sortOrder` trong `resources/views/admin/category/index.blade.php`.
     - Hiển thị cột Thumbnail nhỏ (fallback icon) và link xem trước trang storefront `/danh-muc/{slug}` (khi active).
  2. **Admin Category Banner, Thumbnail & Description:**
     - Cập nhật `Category` model (`$fillable`), `CategoryData` (`?string $bannerPath = null`), `CategoryService::create()/update()/delete()`.
     - Cập nhật `StoreCategoryRequest` & `UpdateCategoryRequest`: validate `image` (thumbnail) và `banner` (`nullable|image|mimes:jpg,jpeg,png,webp|max:4096`), `remove_image` (`boolean`), `remove_banner` (`boolean`), `description` (`nullable|string|max:5000`).
     - Chuẩn hóa lưu trữ qua `Storage::disk(config('filesystems.media_disk', 'public'))` (`categories/thumbnails` hoặc `categories/` và `categories/banners/`).
     - **Reference-safe storage cleanup:** trước khi xóa file cũ khỏi disk khi thay thế hoặc gỡ bỏ ảnh, kiểm tra không còn bản ghi `categories` nào khác (kể cả soft-deleted) tham chiếu cùng `image_path` hoặc `banner_path`.
     - Nâng cấp `resources/views/admin/category/form.blade.php`: tách rõ 2 card/ô upload **Ảnh đại diện (Thumbnail)** và **Ảnh Banner danh mục** với live preview (`FileReader`), kích thước khuyến nghị, checkbox/nút xóa ảnh hiện có, và ô nhập **Mô tả danh mục**.
  3. **Trang Danh mục Storefront riêng (`/danh-muc/{slug}`):**
     - Route mới trong `app/Modules/Sales/Routes/storefront.php`: `GET /danh-muc/{slug}` → `CatalogController::category(string $slug)` (name: `categories.show`).
     - **Xử lý an toàn:**
       - Nếu slug không tồn tại hoặc danh mục `is_active = false` → trả `404` gọn gàng.
       - Nếu danh mục không có `bannerPath` → render header danh mục gọn nhẹ theo design system (không để khung ảnh trống/lỗi).
       - Nếu không có `description` → ẩn khối mô tả.
     - **Tái sử dụng chuẩn kiến trúc:**
       - Gọi `StorefrontCatalogQuery::filterCatalog(['category_id' => $category->id, ...], $cid, $page, 12)` (đã tự động bao gồm sản phẩm thuộc danh mục con nhờ `selfAndDescendantIds()`, tự động batch stock availability & product discounts).
       - Render sản phẩm bằng `<x-storefront.product-card>` kèm `:discount`, `:is-in-stock`, `:show-stock-badge="true"`, `:show-wishlist="true"`, `:is-wishlisted`.
       - Hỗ trợ đầy đủ lọc thương hiệu, khoảng giá, thuộc tính theo danh mục (`AttributeCatalog::listForCategory($category->id)`), sắp xếp, phân trang, breadcrumb phân cấp, SEO meta (`metaTitle`, `metaDescription`, `canonical`).
  4. **Homepage Category Thumbnails (`resources/views/storefront/home.blade.php`):**
     - Liên kết từng tile danh mục nổi bật tới `route('categories.show', $cat->slug)`.
     - Đảm bảo hiển thị ảnh thumbnail sắc nét (`object-fit: cover`, không méo tỉ lệ, `loading="lazy"`, không CLS) và fallback icon gọn đẹp khi danh mục chưa có thumbnail.
     - Cập nhật link danh mục ở header/catalog sidebar (nếu đang dẫn tới `products.index?category_id=...`) hoặc giữ tương thích cả 2 URL.
  5. **Tests (Batch CG-1):**
     - `AdminCategoryTest`: truy cập `GET /admin/categories` trả `200` khi có dữ liệu (regression test lỗi `$sort_order`), upload/replace/remove thumbnail + banner + description, xác nhận reference-safe cleanup trên fake disk, validation reject file không hợp lệ.
     - `StorefrontCategoryPageTest`: `GET /danh-muc/{slug}` hiển thị banner, description, toàn bộ sản phẩm active (kể cả danh mục con), ẩn sản phẩm inactive, trả `404` với danh mục inactive/không tồn tại, fallback sạch khi thiếu banner/description, xác nhận Homepage hiển thị thumbnail và link tới `/danh-muc/{slug}`, xác nhận `QueryCountTest` xanh.

---

### Batch CG-2: Goods Receipt Multi-Item Creation UX, Rich Detail View & Multi-Photo Confirmation Upload
- **Migration:** +1 (`37 → 38`: `create_goods_receipt_images_table`).
- **Phạm vi chi tiết:**
  1. **Model, DTOs & Service (`Inventory` Module):**
     - Tạo `App\Modules\Inventory\Models\GoodsReceiptImage` + relation `images()` trên `GoodsReceipt`.
     - Tạo `GoodsReceiptItemData`, `GoodsReceiptImageData`, `GoodsReceiptDetailData` (bao gồm `code`, `status`, `supplierName`, `purchaseOrderCode`, `supplierInvoiceNo`, `receivedAt`, `postedAt`, `createdByAdminName`, `postedByAdminName`, `subtotalAmount`, `discountAmount`, `totalAmount`, `note`, `items`, `images`).
     - Giải quyết tên Admin (`created_by_admin_id`, `posted_by_admin_id`) và tên Sản phẩm/Biến thể/NCC qua Contract/Port đúng ranh giới module (giữ `ModuleBoundaryTest` 100% xanh — không query trực tiếp model của module khác nếu vi phạm boundary; kiểm tra `ModuleBoundaryTest` để dùng đúng contract `AdminDirectory`/`SupplierDirectory`/`ProductCatalog`).
     - Mở rộng `GoodsReceiptPort` & `GoodsReceiptService`:
       - `createAndPostReceipt(...)`: giữ nguyên chữ ký backward-compatible (thêm tham số tùy chọn `array $images = []` ở cuối) để lưu đồng thời các ảnh xác nhận trong cùng transaction khi lập phiếu.
       - `findReceiptDetail(int $receiptId): ?GoodsReceiptDetailData` — trả đầy đủ thông tin cho trang chi tiết.
       - `attachImages(int $receiptId, array $images, int $actorAdminId, string $actorName): list<GoodsReceiptImageData>` — cho phép nhân viên có quyền bổ sung ảnh xác nhận sau khi phiếu đã nhập (chỉ insert vào `goods_receipt_images` + ghi `AuditLogger`, tuyệt đối không sửa dữ liệu kho/tài chính).
  2. **Admin Routes & Controller (`GoodsReceiptController`):**
     - `GET /admin/goods-receipts/{receiptId}` (`permission:inventory.view`) → `show()`
     - `POST /admin/goods-receipts/{receiptId}/images` (`permission:inventory.receipt.create`) → `storeImages()`
     - Validate ảnh upload: tối đa **10 ảnh/lần**, mỗi ảnh tối đa **5MB**, định dạng `jpg,jpeg,png,webp`; lưu trên `config('filesystems.media_disk', 'public')` dưới thư mục `goods-receipts/{receipt_code}/`.
  3. **Nâng cấp UI Tạo Phiếu Nhập Kho (`resources/views/admin/inventory/receipts/create.blade.php`):**
     - **Hỗ trợ nhập nhiều mặt hàng trong 1 phiếu:**
       - Bảng/danh sách dòng hàng động: nút **"+ Thêm dòng hàng"** (hỗ trợ thêm nhanh không giới hạn số dòng) và nút **Xóa dòng** (giữ tối thiểu 1 dòng).
       - **Bộ chọn Sản phẩm / Biến thể / Đơn vị có tìm kiếm nhanh** (theo tên sản phẩm, SKU, tên biến thể, đơn vị tính) để nhân viên kho chọn nhanh ngay cả khi có hàng trăm mặt hàng.
       - Mỗi dòng gồm: Sản phẩm / Biến thể / Đơn vị, Số lượng, Giá nhập (VND), Thành tiền dòng (tự tính realtime), Mã lô (tùy chọn), Ngày sản xuất (tùy chọn), Hạn sử dụng (tùy chọn).
       - Hiển thị **Tổng số dòng, Tổng số lượng, Tổng giá trị phiếu nhập (VND)** cập nhật realtime ở chân bảng.
       - Giữ lại đầy đủ các dòng đã nhập (`old('items')`) khi gặp lỗi validation để nhân viên không phải nhập lại từ đầu.
       - Tương thích 100% với luồng nhập từ Đơn mua hàng (`?purchase_order_id=...`).
     - **Khu vực Upload nhiều ảnh xác nhận (`images[]`):**
       - Input `multiple` hỗ trợ chọn nhiều ảnh cùng lúc (phiếu giao hàng, hóa đơn NCC, ảnh chụp hàng thực tế), kèm **thumbnail preview trước khi lưu** và nút bỏ chọn từng ảnh.
  4. **Trang Chi Tiết Phiếu Nhập Kho (`resources/views/admin/inventory/receipts/show.blade.php`) & Danh sách (`index.blade.php`):**
     - `index.blade.php`: thêm cột **Người nhập**, **Số mặt hàng**, **Ảnh xác nhận**, và nút **Xem chi tiết** (`route('admin.goods-receipts.show', $r->id)`).
     - `show.blade.php`:
       - Header phiếu: Mã phiếu (`GR-...`), Trạng thái (`POSTED`), Nhà cung cấp, Số hóa đơn NCC, Đơn mua hàng liên kết (nếu có), Ghi chú.
       - Thông tin kiểm soát: **Người lập/nhập kho** (`createdByAdminName`), **Người duyệt/hạch toán** (`postedByAdminName`), **Ngày giờ nhập kho** (`receivedAt` theo `display_timezone`), **Ngày giờ hạch toán** (`postedAt`).
       - Bảng chi tiết mặt hàng đã nhập: STT, Sản phẩm & Biến thể, SKU, Đơn vị bán (`conversion_factor`), Mã lô & NSX/HSD, Số lượng (và SL quy đổi đơn vị cơ sở), Đơn giá nhập, Thành tiền; dòng tổng cộng khớp `total_amount`.
       - **Gallery Ảnh xác nhận nhập kho:** hiển thị lưới thumbnail kèm tên/chú thích, click mở **modal/lightbox xem ảnh kích thước lớn**, hiển thị người tải lên & thời gian tải lên; kèm form tải bổ sung ảnh (chỉ hiện khi user có `inventory.receipt.create`).
  5. **Tests (Batch CG-2):**
     - `GoodsReceiptEnhancementTest`:
       - Tạo 1 phiếu nhập gồm nhiều sản phẩm/biến thể/đơn vị khác nhau + nhiều ảnh xác nhận → xác nhận tạo đủ `goods_receipt_items`, `inventory_batches`, `inventory_batch_balances`, `inventory_transactions`, `goods_receipt_images`, tổng tiền chính xác.
       - Trang chi tiết `GET /admin/goods-receipts/{id}` hiển thị đúng tên nhân viên nhập kho, ngày giờ nhập, danh sách mặt hàng, giá vốn, thành tiền, và ảnh xác nhận.
       - Upload ảnh bổ sung sau khi lập phiếu (`POST /admin/goods-receipts/{id}/images`) thành công với quyền `inventory.receipt.create`, bị `403` khi thiếu quyền, và không thay đổi bất kỳ cột tài chính/tồn kho nào.
       - Xác nhận `Reconciler::violations() === []` (đủ **32 SQL invariants**).
       - Xác nhận `AdminRouteGuardTest` & `ModuleBoundaryTest` xanh.

---

## 5. Risks, Open Questions & Acceptance Criteria

### 5.1 Rủi ro kỹ thuật & Biện pháp kiểm soát
| Rủi ro | Mức độ | Biện pháp giảm thiểu |
|---|---|---|
| Vi phạm `ModuleBoundaryTest` khi `Inventory` lấy tên Admin (`created_by_admin_id`) hoặc `Sales` lấy `CategoryData` | Trung bình | Kiểm tra ranh giới trong `ModuleBoundaryTest`; chỉ gọi qua Contract (`CategoryCatalog`, `ProductCatalog`, `SupplierDirectory`, `AdminDirectory` hoặc query `admins` đúng quy ước hiện tại của module `Inventory`). |
| Vượt ngưỡng truy vấn của `QueryCountTest` trên `/danh-muc/{slug}` hoặc Homepage | Trung bình | Tái sử dụng hoàn toàn `StorefrontCatalogQuery::filterCatalog()` (đã batch stock + discount + wishlist); không query lồng trong Blade loop. |
| Xóa nhầm file ảnh đang được dùng chung giữa nhiều danh mục | Thấp | Thực hiện reference check (`Category::withTrashed()->where('image_path', $old)->orWhere('banner_path', $old)->count() === 0`) trước khi gọi `Storage::disk($mediaDisk)->delete($old)`. |
| `multipart/form-data` upload nhiều ảnh lớn gây lỗi `post_max_size` hoặc mất dữ liệu form nhiều dòng | Thấp | Giới hạn rõ tối đa 10 ảnh/lần, 5MB/ảnh ở cả HTML hint lẫn FormRequest validation; khôi phục `old('items')` đầy đủ khi validation fail. |

### 5.2 Câu hỏi xác nhận cho PM/BA (kèm đề xuất mặc định)
1. **Sản phẩm ở danh mục con trên `/danh-muc/{slug}`:**
   - *Đề xuất mặc định:* Hiển thị tất cả sản phẩm active của danh mục đó **và các danh mục con trực thuộc** (khớp với logic `selfAndDescendantIds()` đang dùng ở `/san-pham?category_id=...`).
2. **Bổ sung ảnh xác nhận sau khi phiếu nhập đã hạch toán (`POSTED`):**
   - *Đề xuất mặc định:* Cho phép nhân viên có quyền `inventory.receipt.create` tải thêm ảnh xác nhận trên trang chi tiết phiếu nhập (chỉ append vào `goods_receipt_images` + ghi Audit Log, không cho phép xóa/sửa dữ liệu số lượng hay giá vốn).

### 5.3 Acceptance Criteria (Điều kiện nghiệm thu)
- [x] **Batch CG-1:**
  - `GET /admin/categories` trả `200 OK` (hết lỗi `Undefined property: CategoryData::$sort_order`).
  - Admin tạo/sửa/xóa được Thumbnail, Banner, Description cho danh mục có live preview, lưu trên `media_disk`, dọn file cũ an toàn theo tham chiếu.
  - `GET /danh-muc/{slug}` hiển thị banner, mô tả và toàn bộ sản phẩm active dùng `<x-storefront.product-card>` (có tồn kho thực, giảm giá, wishlist), trả `404` với danh mục inactive, fallback sạch khi không có banner/mô tả.
  - Homepage category strip hiển thị thumbnail danh mục và dẫn tới `/danh-muc/{slug}` (fallback sạch khi chưa có ảnh).
  - Migration count: **37** (verify `migrate` / `rollback --step=1` / `migrate`).
- [x] **Batch CG-2:**
  - `GET /admin/goods-receipts/create` cho phép thêm/xóa nhiều dòng sản phẩm khác nhau trong 1 phiếu, chọn nhanh sản phẩm/biến thể/đơn vị, tính thành tiền & tổng cộng live, upload nhiều ảnh xác nhận có preview.
  - `GET /admin/goods-receipts/{receiptId}` hiển thị đầy đủ: người nhập kho, người hạch toán, ngày giờ nhập, danh sách mặt hàng/lô/HSD/SL/giá vốn/thành tiền, và thư viện ảnh xác nhận có lightbox.
  - Migration count: **38** (verify `migrate` / `rollback --step=1` / `migrate`).
- [x] **Global Quality Gates (cả 2 batch):**
  - `npm run build` thành công.
  - `composer check` xanh 100%: Pint passed, Larastan Level 6 (504/504 files, 0 errors), PHPUnit (303 passed, 0 failed).
  - `FinancialReconciliationTest` (32 SQL invariants), `QueryCountTest`, `ModuleBoundaryTest`, `AdminRouteGuardTest` đều PASS, không sửa/xóa hay làm yếu bất kỳ test hiện có nào.
