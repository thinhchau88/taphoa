# Hướng dẫn quản trị

Dành cho chủ cửa hàng, quản lý, thủ kho và kế toán. Khu quản trị nằm ở `/admin`. Menu bên trái chỉ hiện các mục mà vai trò của bạn có quyền xem. Mã quyền (ví dụ `order.view`) được ghi để bạn biết cần cấp quyền nào cho nhân viên.

## 1. Bắt đầu

1. Vào `/admin/login`, đăng nhập bằng email (hoặc số điện thoại) và mật khẩu của nhân viên.
2. Tài khoản mẫu sau khi cài đặt: `admin@taphoa.local` / `Admin@123456` (Super Admin). **Đổi mật khẩu ngay** ở hồ sơ cá nhân (`/admin/profile`) và nên đổi email thật.
3. Quên mật khẩu: dùng liên kết **Quên mật khẩu** ở trang đăng nhập (gửi qua email).
4. Giờ hiển thị là giờ Việt Nam; tiền là VND, số lượng là số nguyên.

## 2. Vai trò và phân quyền (RBAC)

Hệ thống có 5 vai trò mặc định. Super Admin có mọi quyền. Các vai trò khác có thể được chỉnh trong **Vai trò & phân quyền**; chỉnh sửa của bạn được giữ nguyên khi cập nhật hệ thống.

| Nhóm chức năng | Quản lý | Thu ngân | Thủ kho | Kế toán |
|---|---|---|---|---|
| Bán tại quầy: `pos.sell` | Có | Có | Không | Không |
| Giảm giá thủ công tại quầy: `pos.discount` | Có | **Không** | Không | Không |
| Xem đơn: `order.view`, `orders.view` | Có | Có | Không | Có |
| Chuyển trạng thái đơn: `orders.update` | Có | Không | Không | Không |
| Hủy đơn: `order.cancel` | Có | **Không** | Không | Không |
| Xem thanh toán: `payment.view` | Có | Có | Không | Có |
| Ghi nhận thu tiền: `payment.record` | Có | Không | Không | Không |
| Hoàn tiền: `payment.refund` | Có | Không | Không | Không |
| Xác nhận chuyển khoản: `payment.confirm_transfer` | Có | Không | Không | Có |
| Công nợ (xem): `credit.view` | Có | Không | Không | Có |
| Công nợ (quản lý, bật/tắt, thu, điều chỉnh, đảo, xóa nợ) | Có | Không | Không | Chỉ `credit.manage` |
| Khách hàng: `customer.view` | Có | Có | Không | Có |
| Sửa khách / đổi nhóm: `customer.update`, `customer.change_group`, `customers.manage` | Có | Không | Không | Không |
| Sản phẩm xem: `product.view`, `products.view` | Có | Có | Có | Không |
| Sản phẩm tạo / sửa: `products.create`, `products.update` | Có | Không | Không | Không |
| Danh mục, thương hiệu: `category.*`, `brand.*` | Có | Không | Không | Không |
| Bảng giá, khuyến mãi: `pricing.*`, `promotion.*` | Có | Không | Không | Không |
| Kho (xem, nhập, điều chỉnh, chuyển đổi): `inventory.*` | Có | Không | Có | Không |
| Nhà cung cấp & đơn mua: `purchase.view`, `purchase.manage` | Có | Không | Có | Không |
| Báo cáo: `report.view`, `reports.view` | Có | Không | Không | Có |
| Xuất CSV: `report.export`; báo cáo tài chính: `report.financial` | Có | Không | Không | Có |
| Nhật ký thông báo: `notification.view` | Có | Không | Không | Có |
| Gửi lại thông báo: `notification.manage` | Có | Không | Không | Không |
| Slider, banner, nội dung nổi bật: `slider.view`, `slider.manage` | Có | Không | Không | Không |
| Xem cài đặt: `setting.view` | Có | Không | Không | Không |
| **Sửa cài đặt: `setting.manage`** | **Chỉ Super Admin** | Không | Không | Không |
| Nhân viên: `admin.view`, `admin.create`, `admin.update`; vai trò: `role.view`, `role.manage` | **Chỉ Super Admin** | Không | Không | Không |

Quyền kho của Thủ kho gồm `inventory.view`, `inventory.receipt.create`, `inventory.receipt.post`, `inventory.adjust.create`, `inventory.adjust.post`, `inventory.convert`.
Các quyền `order.confirm`, `order.process`, `order.ship`, `order.complete`, `credit.write_off`, `admin.assign_roles` có trong danh mục nhưng hiện **chưa được kiểm tra** ở màn hình nào. Chuyển trạng thái đơn chỉ cần `orders.update`; chưa có màn hình xóa nợ khó đòi.

Quyền báo cáo đặc biệt: báo cáo tài chính cần `report.financial`, báo cáo kho cần `inventory.view`, xuất CSV cần thêm `report.export`.

## 3. Các menu

### 3.1 Tổng quan

**Bảng điều khiển** (`/admin`, ai đăng nhập cũng xem được; từng khối tự ẩn theo quyền)
1. Chọn kỳ bằng nút **Hôm nay**, **7 ngày**, **Tháng này**, **Tháng trước** hoặc nhập ngày từ/đến.
2. Khối tài chính (cần `report.financial`): Tổng doanh thu thuần, Doanh thu Online, Doanh thu POS, Lợi nhuận gộp, Tiền đã thu (ròng), Công nợ phải thu; biểu đồ doanh thu và lợi nhuận theo ngày; Tiền thu theo phương thức; Sản phẩm bán chạy.
3. Khối đơn hàng (`order.view`), khách hàng (`customer.view`), cảnh báo kho (`inventory.view`).

**Bán tại quầy (POS)**: xem [hướng dẫn POS](pos-guide.md). Cần `pos.sell`.

### 3.2 Bán hàng

**Đơn hàng** (`order.view`)
- Lọc theo thời gian, kênh (Online/POS), trạng thái đơn và trạng thái thanh toán. Mở một đơn để xem sản phẩm, lịch sử thanh toán và trạng thái.
- Mỗi đơn có 4 trạng thái độc lập: **trạng thái đơn**, **thanh toán**, **kho**, **công nợ**.
- **Luồng trạng thái đơn**: Chờ xác nhận → Đã xác nhận → Đang xử lý → Đang giao hàng → Đã giao hàng → Hoàn tất. Có thể nhảy sang bước sau, không lùi lại. **Đã hủy** và **Hoàn tất** là trạng thái cuối. Đơn **Nhận tại cửa hàng** không được chuyển sang Đang giao hàng.
- **Chuyển trạng thái** (`orders.update`): chọn trạng thái kế tiếp, ghi chú, bấm **Cập nhật trạng thái**.
- **Tồn kho**: khi đặt đơn, hàng được giữ chỗ. Hàng được xuất kho thực sự khi đơn chuyển sang Đang giao hàng, Đã giao hàng hoặc Hoàn tất. Hủy đơn trả hàng giữ chỗ về kho.
- **Đơn MoMo / ZaloPay** phải ở trạng thái Đã thanh toán trước khi xác nhận hoặc xử lý. Đơn COD và chuyển khoản không bị chặn như vậy.
- **Ghi nhận thanh toán** (`payment.record`): chọn **Tiền mặt** hoặc **Chuyển khoản**, nhập số tiền (mặc định là số còn thiếu), mã tham chiếu, bấm **Ghi nhận tiền vào**. Dùng khi thu COD hoặc thu tại cửa hàng.
- **Hủy đơn hàng** (`order.cancel`): bắt buộc nhập lý do. Nếu đơn đã có tiền thu, hệ thống tạo **yêu cầu hoàn tiền** để xử lý ở menu Thanh toán.
- Doanh thu của đơn online được tính khi đơn **Hoàn tất**; đơn POS tính ngay lúc bán.

**Khách hàng** (`customer.view`)
- Xem danh sách, lọc theo nhóm và trạng thái, mở hồ sơ.
- **Đổi nhóm khách** (`customer.change_group`): chuyển giữa các nhóm, ví dụ Bán lẻ ↔ Bán sỉ; giá thay đổi theo bảng giá của nhóm.
- **Khóa / mở khách** (`customer.update`): khách bị khóa không đăng nhập được.

**Nhóm khách hàng** (xem: `customer.view`; thêm, sửa: `customers.manage`): mỗi nhóm có mã, tên, **bảng giá mặc định** (bắt buộc), thứ tự, trạng thái. Mã nhóm không đổi được sau khi tạo.

**Bảng giá** (xem: `pricing.view`; sửa: `pricing.manage`)
1. **Tạo bảng giá**: mã (duy nhất), tên, mô tả, ngày bắt đầu/kết thúc, trạng thái.
2. Mở bảng giá, thêm dòng giá: chọn **đơn vị bán của biến thể**, **SL tối thiểu** (bậc giá theo số lượng, từ 1 trở lên), **giá** (VND, số nguyên), hiệu lực, lý do đổi.
3. Ví dụ bậc giá: Thùng, SL tối thiểu 1, giá 100.000; SL tối thiểu 5, giá 95.000.
4. Nhóm khách dùng bảng giá của nhóm. Sản phẩm thiếu giá trong bảng giá của khách sẽ không bán được cho khách đó (hệ thống không tự lấy giá khác).

**Khuyến mãi** (xem: `promotion.view`; sửa: `promotion.manage`)
- Trường: **mã** (chữ, số, `_`, `-`), tên, mô tả, **phạm vi** (Toàn đơn / Sản phẩm / Danh mục), **kiểu giảm** (Phần trăm / Số tiền cố định), giá trị giảm, đơn tối thiểu, **cho phép cộng dồn**, nhóm khách áp dụng (hoặc tất cả), sản phẩm/danh mục áp dụng, giới hạn tổng lượt và lượt/khách, thời gian, trạng thái.
- Luật áp dụng: mỗi đơn **một** mã. Dòng hàng giá sỉ hoặc giá theo bậc số lượng **không** được giảm, trừ khi khuyến mãi bật **cho phép cộng dồn**. Đơn tối thiểu tính trên các dòng được áp dụng. Số giảm không vượt quá giá trị các dòng đó. Mã `CHAO2026` (dữ liệu mẫu) từ chối khách sỉ.
- Nút **Bật/tắt** trên danh sách để dừng chương trình nhanh.
- Mã chỉ dùng ở website; POS chưa có ô nhập mã khuyến mãi.

### 3.3 Hàng hóa

**Danh mục** (`category.view` / `category.manage`) và **Thương hiệu** (`brand.view` / `brand.manage`): thêm, sửa, xóa; danh mục có cấp cha-con; dữ liệu đang được sản phẩm dùng thì không xóa được.

**Sản phẩm** (xem: `products.view`; tạo: `products.create`; sửa: `products.update`)
1. **Thêm** sản phẩm: danh mục (bắt buộc), thương hiệu, tên, mô tả, **loại** (Đơn giản / Có biến thể), SKU, mã vạch, **Đơn vị cơ sở**, trọng lượng, **theo dõi hạn dùng**, số ngày hạn tối thiểu, số ngày cảnh báo cận hạn, cho phép đổi trả, **trạng thái** (Nháp / Đang bán / Ngừng bán), nổi bật, SEO, ảnh (tối đa 2 MB mỗi ảnh).
2. Chỉ sản phẩm ở trạng thái **Đang bán** (ACTIVE) mới hiện trên website và POS.
3. Trong trang sửa: **Thêm biến thể thủ công** (SKU duy nhất, tên, mã vạch) hoặc tạo biến thể hàng loạt từ thuộc tính; xóa biến thể (phải còn ít nhất một); xóa ảnh.
4. Mỗi biến thể có khu vực **Đơn vị tính & Đóng gói bán hàng**: thêm đơn vị đóng gói mới (ví dụ Lốc 6 x6, Thùng 24 x24), đặt SKU/mã vạch riêng, bật/tắt kênh bán (Online, POS, Nhập mua) và trạng thái hoạt động. Hệ số quy đổi tự động khóa khi đơn vị đã phát sinh lịch sử kho hoặc đơn hàng. Tồn kho tách độc lập theo từng đơn vị đóng gói, không tự quy đổi ngầm.
5. Sau khi tạo sản phẩm, vào **Bảng giá** để nhập giá cho từng đơn vị bán, và **Nhập hàng** để có tồn.

**Thuộc tính** (xem: `products.view`; tạo: `products.create`; sửa giá trị: `products.update`): thuộc tính như Màu sắc, Dung tích; kiểu SELECT/TEXT/NUMBER; đánh dấu thuộc tính **dùng tạo biến thể**, **lọc được** (hiện bộ lọc trên website), **hiển thị**. Thêm hoặc xóa giá trị cho từng thuộc tính.

### 3.4 Kho & mua hàng

**Tồn kho** (`inventory.view`): tồn theo biến thể và đơn vị: tồn thực, đã giữ chỗ, khả dụng, giá vốn.

**Lô hàng & HSD** (`inventory.view`): danh sách lô, số lượng còn, ngày sản xuất, hạn dùng. Xuất kho theo **FEFO**: lô hết hạn sớm nhất được xuất trước, trong cùng đơn vị đóng gói.

**Nhập hàng** (xem danh sách: `inventory.view`; tạo: `inventory.receipt.create`; ghi sổ: `inventory.receipt.post`)
1. Bấm **Tạo phiếu nhập**. Chọn nhà cung cấp, số hóa đơn NCC, ghi chú.
2. Thêm dòng: chọn đơn vị bán, **số lượng** (số nguyên ≥ 1), **giá nhập**, **số lô**, ngày sản xuất, **hạn dùng**.
3. Với sản phẩm theo dõi hạn dùng, nhập đủ hạn dùng. Cùng số lô nhưng khác hạn dùng bị từ chối.
4. Lưu: phiếu được ghi sổ ngay, tồn tăng, giá vốn được cập nhật.
5. Để nhập theo đơn mua: mở **Đơn mua hàng** → **Nhận hàng vào kho**; phiếu tự điền dòng hàng và cập nhật số đã nhận (Nhận một phần / Đã nhận đủ).

**Điều chỉnh kho** (xem: `inventory.view`; tạo / hủy phiếu nháp: `inventory.adjust.create`; xác nhận: `inventory.adjust.post`)
1. Tạo phiếu: **loại** (Kiểm kê kho, Hư hỏng, Hủy hết hạn, Điều chỉnh sai lệch, Khác), **lý do** (ít nhất 3 ký tự), đơn vị bán, lô (tùy chọn), **số lượng thay đổi** (khác 0; âm là giảm, dương là tăng), giá vốn nếu tăng.
2. Phiếu ở trạng thái **Nháp**. Người có `inventory.adjust.post` bấm xác nhận để ghi sổ; hoặc hủy phiếu nháp.
3. Không thể giảm quá lượng đang có ở lô.

**Lịch sử kho** (`inventory.view`): sổ biến động nhập, xuất, điều chỉnh; không sửa được.

**Cảnh báo kho** (`inventory.view`): hai bảng **Hàng sắp hết** và **Lô hết hạn & cận hạn**. Hiện ngưỡng cố định 10 đơn vị và 30 ngày (xem phần 6). Mỗi sáng 06:00 hệ thống còn gửi email tổng hợp nếu đã bật thông báo.

**Chuyển đổi đơn vị** (`inventory.convert`): tách lẻ hoặc gộp đơn vị đóng gói (ví dụ mở `1 Thùng 24 → 24 Chai` hoặc gộp `24 Chai → 1 Thùng 24`) trong **cùng một lô đang hoạt động**. Hệ thống tự gợi ý lô hết hạn sớm nhất (**FEFO**), kiểm tra chia hết nguyên, bảo toàn 100% đơn vị cơ sở và giá vốn đến từng đồng, ghi 2 dòng sổ kho (`CONVERT_OUT` / `CONVERT_IN`). Chứng từ là bất biến (append-only); nếu nhập nhầm và số dư đơn vị đích chưa phát sinh giao dịch nào tiếp theo, có thể bấm **Tạo phiếu hủy ngược** ngay trong chi tiết phiếu để hoàn nguyên chính xác tồn kho và giá vốn gốc.

**Nhà cung cấp** (xem: `purchase.view`; sửa: `purchase.manage`): mã `NCC-...` tự sinh, tên, người liên hệ, điện thoại, email, mã số thuế, địa chỉ. Nhà cung cấp đã có đơn mua thì không xóa được, chỉ ngừng hoạt động.

**Đơn mua hàng** (xem: `purchase.view`; tạo, hủy: `purchase.manage`)
1. **Tạo**: chọn nhà cung cấp (đang hoạt động), ngày dự kiến, ghi chú, các dòng (đơn vị bán, SL, giá nhập). Đơn được tạo ở trạng thái **Đã đặt hàng** (ORDERED).
2. Nhận hàng qua nút **Nhận hàng vào kho** (cần `inventory.receipt.create`). Trạng thái chuyển Nhận một phần → Đã nhận đủ.
3. **Hủy** đơn cần nhập lý do và chỉ được khi chưa nhận hàng.

### 3.5 Tài chính

**Thanh toán** (`payment.view`): bảng giao dịch (lọc theo mục đích, trạng thái) và bảng **Yêu cầu hoàn tiền**. Hoàn tiền (`payment.refund`): ở dòng yêu cầu **Đang chờ**, nhập số tiền, bấm hoàn; ghi nhận sau khi bạn đã trả tiền thật cho khách. Hệ thống không tự chuyển tiền.

**Chuyển khoản ngân hàng** (xem: `payment.view`; nhập tay / CSV: `payment.record`; xác nhận / từ chối: `payment.confirm_transfer`)
1. Khi có tiền vào tài khoản, nhập giao dịch bằng tay (số tiền, thời gian, nội dung, mã giao dịch, người gửi) hoặc **nhập sao kê CSV** (tối đa 1 MB / 1.000 dòng; cột bắt buộc: mã giao dịch, ngày giờ, số tiền ghi có, nội dung; dấu phân cách `,` hoặc `;`; dòng trùng mã bị bỏ qua).
2. Hệ thống tìm mã tham chiếu trong nội dung và gắn trạng thái: **Gợi ý** (một đơn khớp đúng số tiền) hoặc **Chưa khớp**.
3. Kiểm tra sao kê thật, rồi bấm **Xác nhận** để ghi thanh toán (với Chưa khớp thì nhập mã đơn thủ công). Hoặc **Từ chối** kèm lý do.
4. Gợi ý không tạo thanh toán; chỉ bước xác nhận mới tạo. Mỗi giao dịch chỉ tạo tối đa một thanh toán. Nếu khách chuyển thừa, phần thừa thành yêu cầu hoàn tiền.
5. Cần đặt tài khoản nhận tiền ở **Cài đặt** nhóm `bank`, nếu không khách không thấy lựa chọn chuyển khoản.

**Công nợ khách hàng** (xem: `credit.view`)
- Danh sách khách và dư nợ; mở khách để xem các khoản nợ và **sổ cái công nợ** (bất biến, chỉ ghi thêm).
- **Bật/tắt mua ghi nợ** cho khách (`credit.enable_customer`). Không có hạn mức: bật là khách mua nợ được; tắt thì chặn. Khách lẻ tại quầy không bao giờ mua nợ.
- **Thu nợ** (`credit.record_payment`): phương thức, số tiền, mã tham chiếu, ghi chú. Thu nợ là tiền thu, không phải doanh thu.
- **Điều chỉnh** (`credit.adjust`): số tiền cộng/trừ kèm lý do bắt buộc.
- **Đảo bút toán** (`credit.reverse`): đảo một dòng sổ cái, bắt buộc lý do.
- Các loại dòng sổ cái: Ghi nợ đơn hàng, Thu nợ, Điều chỉnh công nợ, Đảo bút toán, Xóa nợ khó đòi (chưa có màn hình thao tác).

**Báo cáo** (`report.view`, kiểm quyền theo từng báo cáo)
- Chọn báo cáo từ trang chính, đặt khoảng ngày và bộ lọc rồi xem. Nút xuất **CSV** cần `report.export`.
- Báo cáo tài chính (`report.financial`): Doanh thu theo ngày, Lợi nhuận gộp theo ngày, Giá vốn hàng bán theo đơn, Thanh toán (tiền thực thu), Công nợ khách hàng, Hoàn tiền, Doanh số theo sản phẩm, Doanh số theo danh mục, Doanh thu theo nhóm khách hàng, Online so với POS.
- Báo cáo kho (`inventory.view`): Tồn kho hiện tại, Giá trị tồn kho, Chi tiết lô hàng, Hàng hết hạn & cận hạn, Hàng sắp hết, Lịch sử nhập – xuất kho.
- Đơn hủy không tính. Giá vốn lấy từ giá vốn lúc bán, không phải giá hiện tại.

### 3.6 Nội dung & hệ thống

**Nhật ký thông báo** (xem: `notification.view`; gửi lại: `notification.manage`): lọc theo loại, kênh (email, Zalo), trạng thái, mã đơn, người nhận. Trạng thái: Đang chờ gửi, Đã gửi, Thất bại, **Bỏ qua (chưa cấu hình)**. Thông báo Thất bại có nút **Gửi lại**; hệ thống cũng tự thử lại mỗi 15 phút.

**Slider & banner** (xem: `slider.view`; sửa: `slider.manage`)
- Slider: tiêu đề, phụ đề, ảnh (JPG/PNG/WEBP, tối đa 3 MB), liên kết (đường dẫn nội bộ bắt đầu bằng `/` hoặc `http(s)://`), chữ trên nút, thứ tự, thời gian hiển thị, trạng thái.
- Banner có thêm **vị trí**: Ô banner trang chủ (hàng 3 ô) hoặc Banner rộng trang chủ.
- Trang **Nội dung nổi bật** (`/admin/featured`) chọn danh mục và sản phẩm hiện ở trang chủ.

**Nhân viên** (`admin.view`, `admin.create`, `admin.update`): thêm nhân viên (họ tên, email duy nhất, điện thoại, mật khẩu 8 ký tự có chữ và số, ảnh đại diện, **vai trò**), sửa, **Khóa/mở** tài khoản.

**Vai trò & phân quyền** (xem: `role.view`; sửa: `role.manage`): tạo vai trò mới, tick các quyền, lưu. Nên tạo vai trò riêng thay vì cấp Super Admin. Vai trò hệ thống có sẵn không nên xóa.

**Cài đặt** (xem: `setting.view`; sửa: `setting.manage`, chỉ Super Admin). Các nhóm:

| Nhóm | Khóa | Ý nghĩa |
|---|---|---|
| store | name, phone, email, address, tax_code, announcement | Thông tin cửa hàng, dòng thông báo đầu trang |
| shipping | flat_fee, free_threshold | Phí giao cố định; ngưỡng miễn phí giao (trống = không miễn) |
| inventory | low_stock_threshold, near_expiry_warning_days | Ngưỡng cảnh báo (xem phần 6) |
| bank | enabled, bank_name, bank_bin, account_number, account_name, transfer_prefix | Tài khoản nhận chuyển khoản. **Cần có tên ngân hàng, số tài khoản, chủ tài khoản** thì khách mới thấy lựa chọn chuyển khoản |
| notification | email_enabled, customer_email_enabled, admin_emails, zalo_enabled, admin_zalo_phones, các template ZNS, stock_alert_digest_enabled | Bật/tắt email, Zalo, email tổng hợp cảnh báo kho |
| receipt | footer | Dòng cuối hóa đơn POS |
| order | gateway_payment_timeout_minutes, return_window_days | Hiện chưa có tác dụng (xem phần 6) |

Khóa API cổng thanh toán và mật khẩu email nằm trong tệp môi trường `.env` trên máy chủ, **không** chỉnh trong màn hình Cài đặt (xem tài liệu cấu hình môi trường).

## 4. Quy trình thường ngày

### Đơn online COD
1. Khách đặt → đơn **Chờ xác nhận**.
2. Mở đơn, **Chuyển trạng thái** sang Đã xác nhận → Đang xử lý → Đang giao hàng (xuất kho).
3. Giao xong chuyển **Đã giao hàng**, thu tiền xong bấm **Ghi nhận tiền vào**, rồi chuyển **Hoàn tất**.

### Đơn chuyển khoản
1. Khách đặt và chuyển tiền theo nội dung hiển thị.
2. Vào **Chuyển khoản ngân hàng**, nhập sao kê hoặc CSV, kiểm tra gợi ý và **Xác nhận**.
3. Đơn chuyển sang **Đã thanh toán**; xử lý đơn như trên.

### Nhập hàng mới
**Nhà cung cấp** (nếu mới) → **Đơn mua hàng** → khi hàng về, **Nhận hàng vào kho** → nhập số lô, hạn dùng → kiểm tra ở **Tồn kho** và **Lô hàng & HSD**.

### Kiểm kê, hàng hư
**Điều chỉnh kho** → tạo phiếu với lý do → người có `inventory.adjust.post` xác nhận.

### Bật khách mua sỉ / mua nợ
**Khách hàng** → mở hồ sơ → **Đổi nhóm** sang nhóm sỉ; **Công nợ khách hàng** → mở khách → bật mua ghi nợ.

## 5. Xử lý sự cố

| Hiện tượng | Nguyên nhân | Cách xử lý |
|---|---|---|
| Menu thiếu mục | Vai trò chưa có quyền | Cấp quyền ở **Vai trò & phân quyền** |
| 403 khi mở trang | Thiếu quyền của trang đó | Xem mã quyền ở các mục trên |
| Khách không thấy chuyển khoản | Thiếu tên ngân hàng, số tài khoản hoặc chủ tài khoản, hoặc `bank.enabled` tắt | Điền ở **Cài đặt** (cần Super Admin) |
| MoMo / ZaloPay không hiện | Chưa cấu hình khóa cổng trong `.env` | Cấu hình, xem tài liệu tích hợp |
| Không chuyển được đơn sang Xác nhận (đơn ví) | Đơn ví chưa Đã thanh toán | Chờ cổng báo thành công |
| "Không thể chuyển ... sang ..." | Đi ngược hoặc từ trạng thái cuối | Chọn trạng thái hợp lệ trong danh sách |
| "Chỉ đơn giao hàng mới chuyển sang Đang giao hàng" | Đơn nhận tại cửa hàng | Chuyển thẳng sang Đã giao hàng hoặc Hoàn tất |
| Giao dịch CSV bị bỏ qua | Trùng mã giao dịch, tiền ra, hoặc dòng lỗi | Xem danh sách dòng lỗi sau khi nhập |
| Chuyển khoản "Chưa khớp" | Sai nội dung, sai số tiền, khớp nhiều đơn, đơn đã hủy hoặc đã trả đủ | Chọn đúng đơn thủ công hoặc Từ chối |
| Đơn không còn đủ hàng lúc xuất | Tồn của đúng đơn vị đóng gói không đủ | Nhập thêm hàng, điều chỉnh kho, hoặc dùng **Chuyển đổi đơn vị** nếu còn hàng ở đơn vị đóng gói khác cùng sản phẩm |
| Phiếu nhập báo trùng số lô khác hạn | Cùng số lô nhưng hạn dùng khác | Dùng số lô khác hoặc sửa hạn dùng |
| Thông báo "Bỏ qua (chưa cấu hình)" | Chưa có cấu hình email/Zalo | Cấu hình kênh rồi bật trong Cài đặt |
| Thông báo Thất bại | Lỗi nhà cung cấp | Bấm **Gửi lại**; kiểm tra hàng đợi (queue worker) đang chạy |

## 6. Điểm cần lưu ý (code và tài liệu chưa khớp)

- **Cảnh báo kho** luôn dùng ngưỡng 10 đơn vị và 30 ngày, không đọc `inventory.low_stock_threshold` và `inventory.near_expiry_warning_days`. Email cảnh báo hằng ngày thì dùng ngưỡng cài đặt.
- `order.gateway_payment_timeout_minutes` hiện không được dùng: đơn ví hết hạn sau 15 phút cố định.
- `shipping.pickup_enabled` hiện không được dùng: lựa chọn **Nhận tại cửa hàng** luôn hiện.
- `order.return_window_days` chưa có tác dụng vì chưa có quy trình đổi trả.

## 7. Chưa có

- **Đổi/trả hàng**: không có phiếu trả, không có màn hình hoàn hàng về kho. Hiện chỉ hủy đơn (có hoàn tiền) và điều chỉnh kho thủ công.
- **Ca làm việc / chốt ca, giữ hóa đơn tạm** ở POS.
- **Tự động nhận sao kê ngân hàng**: chỉ nhập tay hoặc CSV.
- **Admin tạo đơn qua điện thoại**.
- **Khách tự trả nợ trên website**, khách tự xin lên giá sỉ.
- **Xóa nợ khó đòi** (quyền có nhưng chưa có màn hình).
- **Đánh giá sản phẩm**.
- **Khôi phục mật khẩu khách bằng OTP** điện thoại hoặc Zalo.
- **Ô nhập mã khuyến mãi** ở POS.
