# Kế Hoạch Triển Khai: Quản Lý Đa Đơn Vị Đóng Gói & Chuyển Đổi Đơn Vị Tồn Kho (Stock Conversion)

- **Ngày lập:** 2026-12-12
- **Vai trò lập kế hoạch:** Senior Developer / Technical Lead
- **Trạng thái:** **Hoàn tất cả 3 đợt (`Batch SC-1`, `Batch SC-2`, `Batch SC-3`) — Đã xuất báo cáo nghiệm thu cuối cùng**
- **Tài liệu tham chiếu gốc:**
  - `docs/inventory-lifecycle.md` (§2, §3, §4, §8, §9)
  - `docs/architecture-diagrams/08-stock-conversion-sequence.md`
  - `docs/data-dictionary.md` (`stock_conversions`, `stock_conversion_items`)
  - `docs/database-indexes.md` (`stock_conversions`, `stock_conversion_items`)
  - `docs/admin-guide.md`, `docs/PROJECT_PROGRESS.md`

---

## 1. Kiểm Toán Hiện Trạng (Audit Baseline)

### 1.1 Baseline hệ thống đã xác minh (sau Batch 5 — commit `4797036`)
- **Migrations:** `34` migrations.
- **Chất lượng mã nguồn:** Pint passed; Larastan Level 6 **486/486 files (0 errors)**.
- **Kiểm thử tự động:** **285 passed, 0 skipped, 0 failed (3,160 assertions)** — bao gồm `ConcurrencyTest` (7/7), `FinancialReconciliationTest` (8/8 — 30 bất biến SQL), `QueryCountTest` (7/7), `ModuleBoundaryTest` (3/3), `AdminRouteGuardTest` (3/3).

### 1.2 Những phần đã có sẵn trong hệ thống
| Hạng mục | Hiện trạng trong code | Vị trí |
|---|---|---|
| Bảng `units` & `product_variant_units` | **Đã có đầy đủ** (`conversion_factor`, `is_basis`, `basis_key` UK, `chk_product_variant_units_1..2`, composite UK `(id, product_variant_id)`). | `2026_12_07_000230_create_units_table.php`, `2026_12_07_000250_create_products_tables.php`, `UnitSeeder.php` (`CAI`, `CHAI`, `LON`, `GOI`, `HOP`, `LOC`, `THUNG24`, `KG`) |
| Backend thêm đơn vị đóng gói | **Đã có** `ProductService::addVariantUnit()` nhưng chưa có UI Admin, chưa có `updateVariantUnit` / khóa sửa `conversion_factor` khi đã phát sinh tồn kho. | `app/Modules/Product/Services/ProductService.php` |
| Tồn kho tách độc lập theo đơn vị bán | **Đã hoàn thiện & kiểm thử** (`inventory_batch_balances`, `inventory_stocks`, `StockQuery::sellableAvailability`, tuyệt đối không tách ngầm khi bán). | `app/Modules/Inventory/` |
| Phân quyền `inventory.convert` | **Đã seed sẵn** (gán cho Manager & Warehouse staff). | `database/seeders/RolePermissionSeeder.php` |
| Menu sidebar `"Chuyển đổi đơn vị"` | **Đã khai báo sẵn** trỏ tới `admin.stock-conversions.index` (`permission: inventory.convert`), hiện bị mờ vì chưa có route. | `config/navigation.php` (dòng 53) |

### 1.3 Những phần còn thiếu cần xây dựng
1. **UI & nghiệp vụ quản lý đa đơn vị bán trên sản phẩm (`Product` module):** Admin hiện chưa thêm/sửa/ngừng dùng được đơn vị đóng gói thứ 2, thứ 3 (VD: `Thùng 24 = 24 Chai`) trên màn hình sửa sản phẩm.
2. **Bảng CSDL chuyển đổi kho (`Inventory` module):** Chưa có migration tạo `stock_conversions` và `stock_conversion_items`.
3. **Lõi chuyển đổi & hủy ngược (`Inventory` module):** Chưa có `CONVERT_OUT`/`CONVERT_IN` trong `InventoryTransactionType`, `StockConverted` event, `StockConversionPort` / `StockConversionService`, kiểm tra chia hết nguyên, chuyển giá vốn chính xác và cơ chế hủy ngược (*Reversal*).
4. **Màn hình Admin (`/admin/stock-conversions`):** Chưa có Controller, FormRequest, Blade views để tạo phiếu tách/gộp đơn vị, xem chi tiết, và hủy ngược.
5. **Báo thiếu hàng kèm đơn vị thay thế & Chuyển đổi nhanh tại POS:** `StockAllocationService` mới báo thiếu số lượng của đơn vị đang chọn, chưa nêu số lượng sẵn có ở đơn vị khác cùng biến thể; POS chưa có phím tắt mở thùng nhanh khi bán lẻ hết hàng.
6. **Kiểm soát bất biến kế toán kho (`Reconciler.php`):** Chưa có SQL invariant kiểm tra tổng `basis_quantity_change = 0` và `cost_change = 0` cho từng phiếu `STOCK_CONVERSION`.

---

## 2. Quy Tắc Nghiệp Vụ & Ràng Buộc Kỹ Thuật Bắt Buộc

Tuân thủ nghiêm ngặt `docs/inventory-lifecycle.md` (§2, §4, §9) và `docs/architecture.md`:

1. **Không bao giờ chuyển đổi ngầm (Zero Silent Conversion):**
   - Bán hàng Online và POS tiếp tục trừ kho **tuyệt đối trên đúng `product_variant_unit_id` được chọn**.
   - Chuyển đổi đơn vị luôn là thao tác **chủ động, có phân quyền (`inventory.convert`), có lý do bắt buộc, ghi sổ kho và audit log**.
2. **Bảo toàn số lượng theo đơn vị cơ sở (Exact Whole-Number Basis Conservation):**
   - Chỉ chuyển đổi giữa **2 đơn vị khác nhau của cùng 1 `product_variant_id`** trong **cùng 1 `inventory_batch_id`** (khóa ngoại ghép đảm bảo ở cả tầng DB và Service).
   - Quy tắc chia hết nguyên:
     ```text
     basis_quantity = source_quantity × source_conversion_factor
     basis_quantity mod target_conversion_factor == 0
     target_quantity = basis_quantity ÷ target_conversion_factor
     ```
   - Hỗ trợ cả 2 chiều: **tách lẻ** (VD: `1 Thùng 24 → 24 Chai`, `1 Thùng 24 → 4 Lốc 6`) và **gộp lại** (VD: `24 Chai → 1 Thùng 24` trong cùng 1 lô). Từ chối số lượng không chia hết (VD: `23 Chai → Thùng 24`).
3. **Bảo toàn giá vốn đến từng đồng (Zero Rounding Drift — §4):**
   - Không chia giá vốn bằng số thực làm thất thoát làm tròn:
     ```text
     cost_moved = source_balance.total_cost                                           nếu source_quantity == source_balance.on_hand_quantity
                = round(source_balance.total_cost × source_quantity ÷ on_hand_qty)   ngược lại (qua Money::ratio)
     ```
   - Khi số lượng nguồn về `0`, `total_cost` nguồn về đúng `0.00` (thỏa `chk_inventory_batch_balances_3`).
   - Trên mỗi dòng chuyển đổi: `CONVERT_OUT` (`-basis_quantity`, `-cost_moved`) + `CONVERT_IN` (`+basis_quantity`, `+cost_moved`) luôn cộng lại bằng `0`.
4. **Điều kiện lô hàng & trạng thái đơn vị:**
   - Lô hàng phải ở trạng thái `ACTIVE` (không `BLOCKED`, `EXPIRED`, `DEPLETED`).
   - Chỉ chuyển đổi phần **khả dụng** (`on_hand_quantity - reserved_quantity >= source_quantity`), tuyệt đối không chạm vào hàng đã giữ (`reserved_quantity`).
   - Đơn vị đích (`target`) phải `is_active = true`; đơn vị nguồn (`source`) được phép `is_active = false` để xả nốt tồn kho cũ.
   - Đề xuất mặc định lô hàng theo thứ tự **FEFO** (`expires_on ASC NULLS LAST, received_at ASC, id ASC`).
5. **Bất biến & Hủy ngược (Append-only & Reversal):**
   - `stock_conversions` và `stock_conversion_items` là **append-only** (không sửa, không xóa).
   - Chống gửi trùng bằng `idempotency_key` (unique).
   - Sai sót được xử lý bằng **phiếu hủy ngược** (`reverses_conversion_id`, unique — mỗi phiếu chỉ hủy ngược tối đa 1 lần, không hủy ngược phiếu đã là phiếu hủy ngược).
   - Điều kiện hủy ngược (theo §9): số dư đích (`target_balance_id`) **chưa phát sinh bất kỳ giao dịch kho nào sau giao dịch `CONVERT_IN` của phiếu gốc** VÀ còn đủ `availableQuantity >= original.target_quantity`. Hủy ngược khôi phục **đúng nguyên số lượng và đúng nguyên `cost_amount` gốc**.
6. **Chống Deadlock (Bài học từ `ConcurrencyTest` Batch 5):**
   - Đọc trước mọi metadata chỉ đọc (`product_variant_units`, `units`) **trước** khi vào khóa `FOR UPDATE`.
   - Luôn khóa `inventory_stocks` theo thứ tự `product_variant_unit_id ASC`, sau đó khóa `inventory_batch_balances` theo thứ tự `id ASC`. Tuyệt đối không join `products`/`product_variants` trong câu `SELECT ... FOR UPDATE`.
7. **Khóa hệ số quy đổi trên đơn vị sản phẩm (§2):**
   - Không cho phép sửa `conversion_factor` hoặc xóa cứng `product_variant_units` một khi đơn vị đó đã phát sinh giao dịch kho, phiếu nhập, phiếu chuyển đổi hoặc dòng đơn hàng; chỉ cho phép tắt `is_active = false`.
8. **Ranh giới module & bảo mật (`ModuleBoundaryTest`, `AdminRouteGuardTest`):**
   - Các module chỉ giao tiếp qua `Contracts`, `DTOs`, `Enums`, `Events` (`StockConversionPort` trong `Inventory`, `ProductCatalog` trong `Product`).
   - Mọi route Admin/POS mới đều qua `auth:admin`, `active.account` và `permission:...` + CSRF + FormRequest validation.

---

## 3. Tác Động Cơ Sở Dữ Liệu (Database Impact)

- **Tổng số migration sau khi hoàn tất:** `34 → 35` (+1 migration bổ sung duy nhất, **không sửa hay xóa bất kỳ bảng/cột hiện có nào**).
- **Migration mới:** `database/migrations/2026_12_13_000940_create_stock_conversions_tables.php`
  - **Bảng `stock_conversions`:** đúng 100% đặc tả `docs/data-dictionary.md` & `docs/database-indexes.md`:
    - Columns: `id`, `code` (`VARCHAR(30)` UK), `warehouse_id` (FK `warehouses.id` RESTRICT), `reason` (`VARCHAR(255)`), `note` (`TEXT` nullable), `order_id` (nullable FK `orders.id` RESTRICT), `reverses_conversion_id` (nullable UK FK `stock_conversions.id` RESTRICT), `idempotency_key` (`VARCHAR(64)` nullable UK), `total_cost_moved` (`DECIMAL(15,2)` default `0.00`), `created_by_admin_id` (FK `admins.id` RESTRICT), `converted_at` (`DATETIME`), `created_at` (`DATETIME`).
    - Index: `idx_stock_conversions_converted_at (converted_at)`.
  - **Bảng `stock_conversion_items`:** đúng 100% đặc tả `docs/data-dictionary.md` & `docs/database-indexes.md`:
    - Columns: `id`, `stock_conversion_id` (FK RESTRICT), `line_no` (`SMALLINT UNSIGNED`), `product_variant_id` (FK RESTRICT), `inventory_batch_id` (FK RESTRICT), `source_variant_unit_id` (FK RESTRICT), `source_unit_name` (`VARCHAR(50)`), `source_conversion_factor` (`INT UNSIGNED`), `source_quantity` (`INT UNSIGNED`), `target_variant_unit_id` (FK RESTRICT), `target_unit_name` (`VARCHAR(50)`), `target_conversion_factor` (`INT UNSIGNED`), `target_quantity` (`INT UNSIGNED`), `basis_quantity` (`BIGINT UNSIGNED`), `cost_amount` (`DECIMAL(15,2)`), `source_balance_id` (FK RESTRICT), `target_balance_id` (FK RESTRICT), `created_at` (`DATETIME`).
    - Unique: `uq_stock_conversion_items_stock_conversion_id_line_no (stock_conversion_id, line_no)`.
    - Composite FKs:
      - `fk_stock_conversion_items_svui_pvi (source_variant_unit_id, product_variant_id) → product_variant_units(id, product_variant_id)` (`ON DELETE RESTRICT`)
      - `fk_stock_conversion_items_tvui_pvi (target_variant_unit_id, product_variant_id) → product_variant_units(id, product_variant_id)` (`ON DELETE RESTRICT`)
    - Check constraints:
      - `chk_stock_conversion_items_1`: `source_variant_unit_id <> target_variant_unit_id`
      - `chk_stock_conversion_items_2`: `source_quantity > 0 AND target_quantity > 0`
      - `chk_stock_conversion_items_3`: `source_quantity * source_conversion_factor = target_quantity * target_conversion_factor`
      - `chk_stock_conversion_items_4`: `basis_quantity = source_quantity * source_conversion_factor`
      - `chk_stock_conversion_items_5`: `cost_amount >= 0`
  - **Rollback an toàn:** `down()` drop `stock_conversion_items` trước rồi `stock_conversions`.

---

## 4. Lộ Trình Triển Khai Chia 3 Đợt Nhỏ (Incremental Batches)

Áp dụng đúng quy trình dự án: mỗi đợt triển khai độc lập → chạy `npm run build` + `composer check` (Pint, Larastan Level 6, PHPUnit) → xuất báo cáo PM Review → **DỪNG chờ phê duyệt** trước khi sang đợt kế tiếp.

| Đợt | Phạm vi | Migration | Độ phức tạp | Phụ thuộc |
|---|---|---|---:|---|
| **Batch SC-1** | **Quản lý đa đơn vị bán trên sản phẩm** (`Product` module + Admin Product UI) | `0` (giữ `34`) | **Small–Medium** | Baseline hiện tại |
| **Batch SC-2** | **Lõi chuyển đổi đơn vị tồn kho, Hủy ngược & Màn hình Admin** (`Inventory` module + `Reconciler` + Concurrency) | `+1` (`34 → 35`) | **Large** | Batch SC-1 |
| **Batch SC-3** | **Cảnh báo đơn vị thay thế khi thiếu kho + Chuyển đổi nhanh trên POS + Tài liệu cuối** (`Inventory` + `POS` + `docs/`) | `0` (giữ `35`) | **Medium** | Batch SC-2 |

### Chi tiết từng đợt

#### Đợt 1 — Batch SC-1: Quản lý đa đơn vị đóng gói trên sản phẩm (`Product`)
- **Backend (`app/Modules/Product/`):**
  - Mở rộng `ProductCatalog` & `ProductService`:
    - Hoàn thiện `addVariantUnit(int $variantId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null)` (ghi `AuditLogger`, validate `conversion_factor >= 1`, không trùng `unit_id` trên cùng biến thể, không trùng `sku`/`barcode`).
    - Thêm `updateVariantUnit(int $productId, int $variantUnitId, array $attributes, ...)`: cho phép sửa `sku`, `default_purchase_cost`, `min_sale_price`, `is_sellable_online`, `is_sellable_pos`, `is_purchasable`, `sort_order`, `is_active`; **chặn sửa `conversion_factor`** nếu đơn vị đã có giao dịch kho / đơn hàng / phiếu nhập (`variant_unit.factor_locked`); **chặn sửa `is_basis`** (`is_basis` luôn có `conversion_factor = 1`).
    - Thêm `listUnitsByVariant(int $variantId): array` (phục vụ cả Product Admin và Inventory Conversion ở SC-2 qua `ProductCatalog` contract).
  - Thêm routes trong `app/Modules/Product/Routes/admin.php` (guarded by `permission:products.update`):
    - `POST /admin/products/{productId}/variants/{variantId}/units` (`products.variants.units.store`)
    - `PATCH /admin/products/{productId}/units/{variantUnitId}` (`products.variants.units.update`)
    - `POST /admin/products/{productId}/units/{variantUnitId}/barcodes` (`products.units.barcodes.store`)
- **Admin UI (`resources/views/admin/product/form.blade.php`):**
  - Dưới mỗi biến thể trong trang sửa sản phẩm, hiển thị bảng **Đơn vị tính / Đóng gói** (`Đơn vị`, `Hệ số quy đổi so với đơn vị cơ sở`, `SKU`, `Barcode`, `Online / POS / Nhập hàng`, `Trạng thái`), form thêm nhanh đơn vị đóng gói mới (VD: thêm `Thùng 24`, hệ số `24`, SKU, barcode) và thao tác cập nhật/bật-tắt.
- **Tests:** `tests/Feature/Product/VariantUnitManagementTest.php` (thêm đơn vị `Thùng 24 = 24 Chai`, chống trùng đơn vị/SKU/barcode, khóa sửa hệ số khi đã có lịch sử kho, tắt `is_active` vẫn giữ lịch sử, đảm bảo giá & storefront hiển thị đúng đa đơn vị).

#### Đợt 2 — Batch SC-2: Lõi chuyển đổi đơn vị kho, Hủy ngược & Màn hình Admin (`Inventory`)
- **Database:** Migration `create_stock_conversions_tables` (`34 → 35`), kiểm thử `migrate` / `migrate:rollback --step=1` / `migrate`.
- **Permissions:** Bổ sung `inventory.convert.reverse` vào `RolePermissionSeeder` (hoặc dùng chung `inventory.convert` tùy quyết định PM ở mục 6).
- **Backend (`app/Modules/Inventory/`):**
  - Cập nhật `InventoryTransactionType`: thêm `CONVERT_OUT` (`Xuất chuyển đổi đơn vị`) và `CONVERT_IN` (`Nhập chuyển đổi đơn vị`).
  - Tạo Models: `StockConversion`, `StockConversionItem`.
  - Tạo Event: `StockConverted`.
  - Tạo DTOs: `StockConversionData`, `StockConversionItemData`, `ConvertibleBatchOptionData`.
  - Tạo Contract: `StockConversionPort` (bind trong `InventoryServiceProvider`):
    - `listConversions(array $filters = []): LengthAwarePaginator`
    - `findConversion(int $conversionId): ?StockConversionData`
    - `listConvertibleBatches(int $variantId, int $sourceUnitId): array` (sắp xếp FEFO)
    - `convert(array $lines, string $reason, int $actorAdminId, string $actorName, ?string $note = null, ?int $orderId = null, ?string $idempotencyKey = null): StockConversionData`
    - `reverse(int $conversionId, string $reason, int $actorAdminId, string $actorName, ?string $idempotencyKey = null): StockConversionData`
  - Tạo `StockConversionService` cài đặt đầy đủ quy tắc ở Mục 2 (lock order chống deadlock, chia hết nguyên, cost preservation, idempotency, reversal guard, `AuditLogger`, phát `StockConverted` & `StockLevelChanged`).
- **Admin UI (`/admin/stock-conversions`):**
  - Routes trong `app/Modules/Inventory/Routes/admin.php`:
    - `GET /admin/stock-conversions` (`admin.stock-conversions.index`, `permission:inventory.view` hoặc `inventory.convert` — xem Mục 6) → **tự động bật sáng mục menu `"Chuyển đổi đơn vị"` trong `config/navigation.php`**.
    - `GET /admin/stock-conversions/create` (`admin.stock-conversions.create`, `permission:inventory.convert`)
    - `GET /admin/stock-conversions/options` (`admin.stock-conversions.options`, `permission:inventory.convert` — AJAX trả danh sách đơn vị + lô FEFO khả dụng theo sản phẩm/biến thể)
    - `POST /admin/stock-conversions` (`admin.stock-conversions.store`, `permission:inventory.convert`)
    - `GET /admin/stock-conversions/{conversionId}` (`admin.stock-conversions.show`, `permission:inventory.view`)
    - `POST /admin/stock-conversions/{conversionId}/reverse` (`admin.stock-conversions.reverse`, `permission:inventory.convert.reverse`)
  - Blade views: `resources/views/admin/stock-conversion/{index,create,show}.blade.php` (dùng Tabler 1.x đồng nhất với Admin hiện có, có khung tính nhẩm trực quan `1 Thùng 24 (hệ số 24) → 24 Chai (hệ số 1)` + ước tính giá vốn chuyển và chọn lô FEFO).
- **Reconciler & Tests:**
  - Cập nhật `tests/Feature/Qa/Support/Reconciler.php` thêm 2 SQL invariants cho `STOCK_CONVERSION`.
  - Tạo `tests/Feature/Inventory/StockConversionTest.php` kiểm thử đầy đủ:
    - Tách lẻ (`1 Thùng → 24 Chai`) & gộp lại (`24 Chai → 1 Thùng`).
    - Bảo toàn giá vốn khi không chia hết (`500,000đ ÷ 24 chai`, sau đó bán hết 24 chai tổng COGS = đúng `500,000đ`).
    - Chặn số lượng không chia hết (`23 Chai → Thùng 24`), chặn vượt tồn khả dụng (có hàng đang `reserved`), chặn lô `BLOCKED`/`EXPIRED`, chặn đơn vị đích `inactive`, cho phép xả đơn vị nguồn `inactive`, chặn đơn vị khác biến thể ở cả service lẫn DB composite FK.
    - Idempotency key gửi trùng trả về đúng phiếu cũ.
    - Hủy ngược (reversal) khôi phục chính xác số lượng & giá vốn; chặn hủy ngược lần 2; chặn hủy ngược khi số dư đích đã phát sinh giao dịch bán/chuyển khác; chặn hủy ngược phiếu reversal.
    - Xác minh `Reconciler::violations()` = `[]` sau mọi kịch bản.
  - Bổ sung 1 kịch bản race vào `ConcurrencyTest`: tách thùng và bán thùng đồng thời trên cùng 1 lô → không âm kho, không deadlock, `Reconciler` sạch.

#### Đợt 3 — Batch SC-3: Cảnh báo thiếu kho theo đơn vị khác + Phím tắt POS + Cập nhật tài liệu
- **Backend (`Inventory` + `POS`):**
  - Nâng cấp thông báo lỗi `inventory.insufficient_stock` trong `StockAllocationService`: liệt kê rõ tồn khả dụng ở các đơn vị khác của cùng biến thể (VD: `"Không đủ tồn kho khả dụng cho đơn vị Chai (cần 10, còn 0). Cùng sản phẩm ở đơn vị khác: 2 Thùng 24."`) và đính kèm dữ liệu cấu trúc trong `BusinessException` (nếu hỗ trợ) hoặc helper query `StockQuery::alternativeUnitsAvailability(int $variantUnitId)` — **vẫn giữ nguyên tắc 0% tự động chuyển đổi**.
  - Thêm endpoint POS `GET /pos/stock-conversions/options` & `POST /pos/stock-conversions` (`permission:inventory.convert`) trong `app/Modules/POS/Routes/pos.php`.
- **POS UI (`resources/views/pos/index.blade.php` & `resources/js/pos/`):**
  - Khi thu ngân thêm hàng hoặc thanh toán gặp thiếu tồn ở đơn vị lẻ trong khi đơn vị thùng còn hàng (và thu ngân có quyền `inventory.convert`), hiển thị nút **"Chuyển đổi đơn vị ngay"** mở modal điền sẵn nguồn (`Thùng 24`), đích (`Chai`), lô FEFO sớm nhất → bấm xác nhận gọi AJAX `POST /pos/stock-conversions` → cập nhật lại tồn kho trên POS để bán tiếp ngay.
- **Tài liệu:**
  - Cập nhật `docs/stock-workflows.md`, `docs/admin-guide.md`, `docs/pos-guide.md`, `docs/PROJECT_PROGRESS.md`, `docs/CHANGELOG.md` và xuất báo cáo nghiệm thu `docs/improvements/reports/stock-conversion-final-report.md`.

---

## 5. Rủi Ro & Biện Pháp Kiểm Soát

| Rủi ro | Ảnh hưởng | Biện pháp kiểm soát |
|---|---|---|
| Deadlock InnoDB khi vừa chuyển đổi kho vừa bán hàng/nhập hàng | Lỗi 500 hoặc sai tồn kho | Khóa `inventory_stocks` theo `unit_id ASC`, `inventory_batch_balances` theo `id ASC`; tách mọi query đọc metadata khỏi `FOR UPDATE`; kiểm chứng bằng `ConcurrencyTest` trên `taphoa_test_conc`. |
| Sai lệch giá vốn làm tròn khi tách thùng có giá lẻ (VD `500,000 / 24`) | Lệch COGS & báo cáo lãi gộp | Chỉ lưu tổng giá vốn `total_cost` trên balance; chuyển nguyên `cost_moved` qua `Money::ratio` và vét phần dư khi xuất hết; xác minh bằng `Reconciler` (32 SQL invariants). |
| Vi phạm ranh giới module (`Inventory` ↔ `Product` ↔ `POS`) | Fail `ModuleBoundaryTest` | Chỉ gọi qua `ProductCatalog`, `StockConversionPort`, `StockQuery`, DTOs, Enums, Events. |
| Route mới thiếu middleware phân quyền | Fail `AdminRouteGuardTest` | Mọi route mới đều gắn `auth:admin`, `active.account`, `permission:...`. |
| Phá vỡ màn hình / test hiện có | Hồi quy 285 tests | Không sửa ngữ nghĩa bảng/cột cũ; chạy đầy đủ `composer check` (bao gồm `ConcurrencyTest`) sau mỗi đợt. |

---

## 6. Quyết Định Đã Được PM/BA Chốt (2026-12-12)

1. **Phân quyền hủy ngược (`Reversal`):** **Dùng chung quyền `inventory.convert`** (không tạo thêm quyền `inventory.convert.reverse`).
2. **Quyền xem danh sách & chi tiết phiếu chuyển đổi (`/admin/stock-conversions`):** **Dùng `inventory.convert`** cho cả màn hình danh sách, chi tiết, tạo mới và hủy ngược (khớp trực tiếp với `config/navigation.php`).
3. **Phạm vi triển khai:** **Đủ cả 3 đợt (`SC-1 → SC-2 → SC-3`)**, bao gồm phím tắt chuyển đổi đơn vị nhanh tại POS; thực hiện tuần tự từng đợt, kiểm thử và báo cáo sau mỗi đợt.

---

## 7. Tiêu Chí Nghiệm Thu Tổng Thể

Chức năng chỉ được coi là hoàn thành khi đạt đủ:
1. Admin thêm/cấu hình được nhiều đơn vị đóng gói (VD: `Chai` hệ số `1`, `Lốc 6` hệ số `6`, `Thùng 24` hệ số `24`) cho cùng 1 biến thể sản phẩm; hệ số bị khóa khi đã phát sinh giao dịch kho.
2. Admin thực hiện được cả **tách lẻ** (Thùng → Chai/Lốc) và **gộp lại** (Chai/Lốc → Thùng) trong cùng 1 lô hàng, có gợi ý lô FEFO, chống gửi trùng (`idempotency_key`), và hủy ngược an toàn khi chưa phát sinh giao dịch mới trên số dư đích.
3. Tuyệt đối **không tự động chuyển đổi ngầm** khi bán Online/POS; tồn kho từng đơn vị vẫn độc lập hoàn toàn.
4. Tổng số lượng cơ sở và tổng giá vốn bảo toàn 100% (0 đồng thất thoát làm tròn); `Reconciler` (32 SQL invariants) đạt `0 violations`.
5. `npm run build`, `pint --test`, Larastan Level 6 (0 errors), toàn bộ bộ test + `ConcurrencyTest` + test mới đều PASS với 0 regressions.
6. Tài liệu (`stock-workflows.md`, `admin-guide.md`, `pos-guide.md`, `PROJECT_PROGRESS.md`, `CHANGELOG.md`) và báo cáo từng đợt được cập nhật đầy đủ.
