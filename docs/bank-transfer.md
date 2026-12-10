# Chuyển khoản ngân hàng (Phase 11)

Chuyển khoản **không bao giờ tự động thành tiền**. Một dòng sao kê hoặc khoản nhập tay chỉ trở thành thanh toán khi một nhân viên có quyền `payment.confirm_transfer` bấm xác nhận sau khi đối chiếu với sao kê ngân hàng thật. Việc khách báo "đã chuyển" hay quay lại từ trình duyệt không làm đơn được thanh toán.

## Cấu hình (Cài đặt → nhóm `bank`)
| Khóa | Ý nghĩa |
|---|---|
| `bank.enabled` | Bật/tắt lựa chọn chuyển khoản ở checkout |
| `bank.bank_name`, `bank.account_number`, `bank.account_name` | Bắt buộc; thiếu một trong ba thì chuyển khoản bị ẩn ở checkout và checkout từ chối `BANK_TRANSFER` |
| `bank.bank_bin` | Dành cho tạo mã VietQR (chưa dùng) |
| `bank.transfer_prefix` | Tiền tố nội dung chuyển khoản (mặc định `TH`, chỉ chữ/số, tối đa 10 ký tự) |

Không có biến môi trường riêng; chỉ là cài đặt trong CSDL.

## Mã tham chiếu
`prefix + mã đơn bỏ ký tự phân cách`, viết hoa. Ví dụ `ON-261128-0001` → `THON2611280001`. Hiển thị cho khách ở trang chi tiết đơn (`/account/orders/{id}`) cùng số tài khoản và số tiền còn phải trả.

## Đối chiếu
Khi có giao dịch mới (nhập tay hoặc CSV), hệ thống tìm mã tham chiếu trong nội dung (bỏ dấu cách/ký tự đặc biệt):
- **SUGGESTED**: đúng một đơn khớp, đơn chưa hủy, đúng bằng số tiền còn phải trả.
- **UNMATCHED**: không thấy mã, khớp nhiều đơn, đơn đã hủy/đã trả đủ, hoặc sai số tiền (ghi chú giải thích). Nhân viên có thể chọn đơn thủ công khi xác nhận.
Gợi ý **không** tạo thanh toán.

## Xác nhận / từ chối
- Xác nhận (`payment.confirm_transfer`): khóa giao dịch và đơn, ghi `payments` qua `PaymentProcessor` với khóa idempotency `bank-tx-{id}`; số ghi nhận = min(số nhận, số còn phải trả). Thừa tiền → tạo khoản phải hoàn (`OVERPAYMENT`). Đơn đã hủy bị từ chối (từ chối giao dịch và hoàn tiền thủ công).
- Bảo vệ trùng: `bank_reference` là duy nhất; mỗi giao dịch chỉ tạo tối đa một payment (`payment_id` duy nhất); mã tham chiếu đã thành thanh toán không thể xác nhận lại.
- Từ chối bắt buộc có lý do. Mọi thao tác ghi audit log.

## Màn hình quản trị
`/admin/bank-transactions` (menu Tài chính): lọc theo trạng thái/ngày/từ khóa, form nhập tay (`payment.record`), nhập sao kê CSV (`payment.record`), xác nhận/từ chối (`payment.confirm_transfer`). Cảnh báo khi chưa cấu hình tài khoản.

## Nhập CSV
Cột bắt buộc: mã giao dịch, ngày giờ, số tiền (ghi có), nội dung; tùy chọn: ghi nợ, người chuyển. Tên cột chấp nhận tiếng Anh/Việt (`bank_reference`, `ma_giao_dich`, `so_tien`, `ghi_co`, `noi_dung`...). Dấu phân cách `,` hoặc `;`, BOM UTF-8 được chấp nhận. Tối đa 1.000 dòng / 1 MB. Dòng trùng mã bị bỏ qua, dòng tiền ra bị bỏ qua, dòng lỗi được liệt kê.

## Tuyến
`GET admin/bank-transactions` (`payment.view`), `POST admin/bank-transactions` và `.../import` (`payment.record`), `POST admin/bank-transactions/{id}/confirm|reject` (`payment.confirm_transfer`).

## Giới hạn đã biết
- Chưa có tích hợp tự động lấy sao kê (API ngân hàng/webhook như SePay, Casso) — cần nhà cung cấp và hợp đồng; hiện đối chiếu qua CSV/nhập tay.
- Quyền `payment.confirm_transfer` của vai trò Kế toán chỉ có trên CSDL đã seed trước (bước bù quyền); seed mới hoàn toàn chưa cấp cho Kế toán (xem báo cáo).
- Kiểm thử: `tests/Feature/BankTransfer/BankTransferTest.php`.
