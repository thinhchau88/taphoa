# Hướng dẫn bán hàng tại quầy (POS)

Dành cho thu ngân. Màn hình POS ở `/pos` (menu **Tổng quan → Bán tại quầy (POS)**).

## 1. Điều kiện

- Tài khoản nhân viên có quyền `pos.sell` (vai trò **Thu ngân** và **Quản lý** có sẵn).
- Giảm giá thủ công cần thêm `pos.discount`. Mặc định **Thu ngân không có**, chỉ Quản lý có.
- Hủy đơn đã bán cần `order.cancel`. Mặc định **Thu ngân không có**, chỉ Quản lý có.
- Mở thùng / chuyển đổi đơn vị ngay tại quầy cần `inventory.convert` (mặc định **Quản lý** và **Nhân viên kho** có; Thu ngân thường không thấy nút này).
- Đăng nhập tại `/admin/login`. Khách hàng không dùng trang này.

## 2. Bố cục màn hình

- **Bên trái**: ô tìm kiếm, bộ lọc danh mục, lưới sản phẩm (mỗi thẻ có tên, đơn vị, SKU, giá, **Tồn**).
- **Bên phải**: **Khách hàng**, giỏ hàng, **Giảm giá đơn** (chỉ hiện khi có `pos.discount`), **Khách phải trả**, **Thanh toán & Xuất hóa đơn**.
- Thẻ sản phẩm bị mờ và không bấm được khi **hết tồn** hoặc **Chưa có giá**.

## 3. Bán một đơn

1. **Chọn khách** (xem mục 4). Mặc định là **Khách lẻ tại quầy**.
2. **Thêm hàng**:
   - Gõ tên, SKU hoặc mã vạch vào ô tìm kiếm. Danh sách lọc ngay khi gõ. Máy quét mã vạch nhập mã vào ô này, sản phẩm khớp mã hiện ra.
   - Bấm vào thẻ sản phẩm để thêm **1** vào giỏ (bấm lại để thêm). Mỗi đơn vị bán (lon, thùng, ...) là một thẻ riêng với giá và tồn riêng.
   - Lọc nhanh bằng ô **Tất cả danh mục**.
3. **Sửa giỏ**: đổi số lượng ở cột số lượng (không vượt quá tồn khả dụng; số lượng 0 hoặc nút **x** để bỏ dòng), hoặc **Xóa giỏ** để làm lại.
4. Giá và tổng tiền do máy chủ tính lại mỗi lần thêm, sửa, đổi khách. **Khách phải trả** là số cuối cùng.
5. **Giảm giá đơn (₫)** (nếu có quyền): nhập số tiền VND (không phải phần trăm) rồi bấm **Áp dụng**.
6. **Thanh toán** (mục 5), có thể ghi chú ở ô **Ghi chú đơn hàng...**.
7. Bấm **Hoàn tất & In hóa đơn**. Màn hình báo **Đã tạo đơn hàng** kèm mã đơn và nút **In hóa đơn**.
8. Giỏ tự làm mới cho khách tiếp theo.

## 4. Khách hàng

| Loại khách | Giá | Ghi nợ |
|---|---|---|
| **Khách lẻ tại quầy** (không có tên, không điện thoại) | Luôn giá bán lẻ | **Không bao giờ**, phải trả đủ 100% |
| Khách đã đăng ký, nhóm bán lẻ | Giá bán lẻ | Chỉ khi cửa hàng đã bật công nợ cho khách |
| Khách đã đăng ký, nhóm bán sỉ | Giá và bậc số lượng của nhóm sỉ | Chỉ khi đã bật công nợ |

- Tìm khách: nhập tên hoặc số điện thoại vào ô tìm, bấm **Tìm**, rồi chọn trong danh sách.
- Dòng thông tin dưới ô chọn cho biết **Nhóm**, **Bảng giá**, **Nợ hiện tại**.
- Đổi khách thì toàn bộ giá trong giỏ được tính lại theo bảng giá khách đó.
- Khách mới chưa có tài khoản: nhờ quản lý tạo hoặc để khách tự đăng ký trên website. POS chưa có nút tạo khách.

## 5. Thanh toán

Chọn phương thức và số tiền ở khối **Thanh toán & Xuất hóa đơn**. Ô số tiền đầu tiên tự điền sẵn bằng **Khách phải trả**.

| Phương thức | Cách dùng |
|---|---|
| **Tiền mặt** | Mặc định. Thu đúng số tiền của đơn |
| **Chuyển khoản** | Chỉ chọn khi bạn đã thấy tiền về tài khoản. Hệ thống ghi nhận ngay, không chờ đối chiếu |
| **Ví MoMo**, **ZaloPay** | Chỉ ghi nhận khoản đã thu qua ví; POS không tạo mã thanh toán và không kết nối cổng |
| **Ghi nợ (Công nợ)** | Không thu tiền; toàn bộ phần chưa thu ghi vào công nợ khách |

**Thanh toán kết hợp**: dùng ô **+ Thanh toán kết hợp...** để thêm phương thức thứ hai (Tiền mặt, Chuyển khoản, MoMo, ZaloPay) cùng **Số tiền phụ**. Ví dụ: tiền mặt 200.000 và chuyển khoản 150.000.

**Trả một phần / mua nợ phần còn lại**:
1. Nhập số tiền thu thấp hơn tổng đơn.
2. Phần còn thiếu tự ghi vào công nợ của khách.
3. Chỉ làm được với khách đã chọn có bật công nợ. Khách lẻ phải trả đủ.

Các quy tắc cần nhớ:
- Tổng tiền các phương thức không được **vượt** tổng đơn.
- Khoản thanh toán phải lớn hơn 0.
- Ô số tiền hiện chưa có ô "khách đưa / tiền thừa"; bạn tự tính tiền thối.
- Chọn **Ghi nợ** ở phương thức thứ nhất thì số tiền ở ô đó bị bỏ qua, và nếu bạn không thêm phương thức thứ hai, cả đơn ghi nợ.

## 6. In hóa đơn

1. Sau khi hoàn tất, bấm **In hóa đơn**; hóa đơn mở ở tab mới, dùng chức năng in của trình duyệt.
2. Khổ giấy nhiệt 80 mm (cũng in được trên A5). Nội dung: cửa hàng, mã đơn, ngày giờ, thu ngân, khách, từng dòng, giảm giá, tổng, đã thu, còn nợ và phương thức, dòng cảm ơn cuối (do quản lý sửa ở **Cài đặt** → `receipt.footer`).
3. In lại bất cứ lúc nào ở **Lịch sử đơn hàng POS**.

## 7. Lịch sử và hủy đơn

1. Vào `/pos/orders` (**Lịch sử đơn hàng POS**). Lọc theo **mã đơn, tên khách, SĐT**, khoảng ngày, trạng thái thanh toán.
2. Bấm một đơn để xem chi tiết, giao dịch thanh toán, in lại hóa đơn.
3. **Hủy đơn POS** (khung **Hủy đơn POS**, cần `order.cancel`): nhập **lý do** (bắt buộc) và xác nhận.
4. Khi hủy: hàng được trả về đúng lô đã xuất, đơn chuyển **Đã hủy**. Nếu khách đã trả tiền, hệ thống tạo **yêu cầu hoàn tiền**; kế toán hoặc quản lý hoàn tiền thật ở **Tài chính → Thanh toán**. Hệ thống không tự trả tiền cho khách.
5. Hóa đơn đã hủy không hủy lại được.

## 8. Lỗi thường gặp

| Thông báo / hiện tượng | Nguyên nhân | Cách xử lý |
|---|---|---|
| Thẻ sản phẩm bị mờ | Hết tồn hoặc **Chưa có giá** cho nhóm khách đang chọn | Nếu cùng sản phẩm còn hàng ở đơn vị khác (ví dụ còn Thùng 24) và bạn có quyền `inventory.convert`, bấm **Chuyển đổi đơn vị ngay** ngay trên thẻ để mở thùng bán lẻ; hoặc nhờ quản lý nhập hàng / bổ sung giá |
| "Sản phẩm ... chỉ còn N có thể bán... Cùng sản phẩm ở đơn vị khác: ..." | Tồn khả dụng của **đúng đơn vị đó** ít hơn số cần bán. Hệ thống tuyệt đối không tự mở thùng ngầm | Nếu có `inventory.convert`, bấm **Chuyển đổi đơn vị ngay** ngay trong hộp thông báo để mở thùng từ lô FEFO rồi bán tiếp; hoặc giảm số lượng / nhờ quản lý chuyển đổi |
| "Không đủ tồn kho khả dụng ..." | Hàng đã giữ chỗ cho đơn khác | Giảm số lượng hoặc chờ nhập |
| "Bạn không có quyền áp dụng giảm giá..." | Thiếu `pos.discount` | Nhờ quản lý áp dụng |
| "Khách lẻ tại quầy phải thanh toán đủ 100%, không được ghi nợ." | Thu thiếu tiền hoặc chọn Ghi nợ cho khách lẻ | Thu đủ hoặc chọn khách có công nợ |
| "Khách hàng chưa được bật công nợ cho phần tiền còn thiếu." | Khách chưa được bật mua ghi nợ | Thu đủ, hoặc quản lý bật công nợ ở **Công nợ khách hàng** |
| "Tổng tiền thanh toán vượt quá tổng giá trị đơn hàng." | Tổng các khoản thu lớn hơn đơn | Giảm số tiền, tự thối phần thừa |
| "Giỏ hàng POS đang trống." | Chưa thêm hàng | Thêm sản phẩm |
| Không có ô **Giảm giá đơn** | Không có `pos.discount` | Đúng như thiết kế |
| Không thấy nút hủy đơn | Không có `order.cancel` | Nhờ quản lý |
| In hóa đơn bị lệch khổ | Máy in/khổ giấy trình duyệt | Chọn khổ 80 mm, bỏ lề trong hộp thoại in |
| Bị đăng xuất / 403 | Phiên hết hạn hoặc thiếu quyền | Đăng nhập lại, xin cấp quyền `pos.sell` |
| Bấm **Hoàn tất** hai lần liên tiếp | Sau lần thành công giỏ bị làm trống nên lần hai báo "Giỏ hàng POS đang trống." | Chờ thông báo thành công; kiểm tra ở **Lịch sử đơn hàng POS** nếu nghi ngờ |

## 9. Chưa có

- **Chốt ca, mở/đóng két, đối soát tiền mặt theo ca.**
- **Giữ hóa đơn tạm** (nhiều giỏ song song): mỗi quầy một giỏ, xong đơn mới sang đơn khác.
- **Đổi/trả hàng** tại quầy: chỉ có hủy toàn bộ đơn (cần `order.cancel`).
- **Giảm giá theo từng dòng** trên giao diện (chỉ có giảm giá cả đơn).
- **Nhập mã khuyến mãi** ở POS (mã chỉ dùng trên website).
- **Tạo khách mới** ngay trên POS.
- **Ô "khách đưa / tiền thối"** và quét mã vạch tự thêm vào giỏ: hiện phải bấm vào thẻ sản phẩm sau khi quét.
- **Thanh toán MoMo/ZaloPay trực tiếp** (QR) từ POS.
