# Tích hợp MoMo (Phase 11)

Cổng thanh toán MoMo "captureWallet" (API v2) cho đơn hàng online. Mã nguồn: `app/Modules/Payment/Gateways/MomoGateway.php`.
Quy trình trạng thái thanh toán dùng chung với ZaloPay: xem `docs/payment-lifecycle.md` §4.

> Môi trường phát triển/kiểm thử **chỉ dùng sandbox** (`https://test-payment.momo.vn`). Test tự động dùng `Http::fake()` và chữ ký tự tính — không bao giờ gọi MoMo thật hay tạo giao dịch tiền thật.

## 1. Cấu hình (biến môi trường)

| Biến | Ý nghĩa |
|---|---|
| `MOMO_PARTNER_CODE` | Mã đối tác do MoMo cấp |
| `MOMO_ACCESS_KEY` | Access key |
| `MOMO_SECRET_KEY` | Secret key (ký HMAC) — tuyệt đối không commit |
| `MOMO_ENDPOINT` | Mặc định `https://test-payment.momo.vn`; production: `https://payment.momo.vn` |
| `MOMO_REQUEST_TYPE` | Mặc định `captureWallet` |
| `MOMO_TIMEOUT` | Timeout HTTP giây (mặc định 30) |

Cổng chỉ hiển thị ở trang thanh toán khi đủ `partner_code`, `access_key`, `secret_key`, `endpoint`. Chưa cấu hình → ẩn lựa chọn MoMo, và đặt hàng bằng MoMo trả lỗi "chưa được cấu hình".
Khai báo **IPN URL** trên cổng quản trị MoMo (nếu yêu cầu): `https://<domain>/webhooks/payments/momo/ipn`. IPN URL còn được gửi kèm mỗi yêu cầu tạo giao dịch.

## 2. Luồng

1. Checkout tạo `Payment` PENDING + `payment_gateway_transactions` (merchant_ref = `orderId` gửi MoMo, `requestId` trùng giá trị này), hết hạn sau 15 phút.
2. Gọi `POST {endpoint}/v2/gateway/api/create` (không retry tự động để tránh tạo hai giao dịch). Trả `payUrl` → khách được chuyển sang MoMo.
3. MoMo gọi **IPN** `POST /webhooks/payments/momo/ipn` (JSON). Đây là nguồn xác nhận chính. Trang `redirectUrl` (trình duyệt) **chỉ hiển thị**, không đổi trạng thái thanh toán.
4. Nếu mất IPN: `php artisan payments:query-pending` hỏi `POST /v2/gateway/api/query`.
5. Quá hạn: `php artisan payments:expire-pending` — hỏi MoMo lần cuối; nếu chưa thanh toán thì Payment → EXPIRED, hủy đơn chưa thanh toán (nhả tồn kho). Nếu MoMo không phản hồi, giữ PENDING và thử lại lần chạy sau.

## 3. Chữ ký (HMAC-SHA256, hex)

Chuỗi ký = các cặp `key=value` nối bằng `&`, sắp theo thứ tự chữ cái, **có `accessKey`**, khóa = `MOMO_SECRET_KEY`.

- Create: `accessKey, amount, extraData, ipnUrl, orderId, orderInfo, partnerCode, redirectUrl, requestId, requestType`
- Query: `accessKey, orderId, partnerCode, requestId`
- IPN (xác minh): `accessKey, amount, extraData, message, orderId, orderInfo, orderType, partnerCode, payType, requestId, responseTime, resultCode, transId`

So sánh chữ ký bằng `hash_equals` (thời gian hằng). `accessKey` lấy từ cấu hình, không tin giá trị trong payload.

## 4. Bảo mật & chống trùng

- Chữ ký sai → HTTP 400, payload vẫn được lưu (`payment_gateway_callbacks`, `signature_valid=0`, `REJECTED`), không đổi gì.
- Chống trùng 2 lớp: (a) `payload_hash = sha256(payload)` unique theo `(gateway, payload_hash)` (race-safe, bắt lỗi unique); (b) chỉ Payment đang `PENDING` mới được đổi — callback thứ hai cho cùng giao dịch trả 204 mà không cộng tiền lần nữa.
- Số tiền lấy từ bản ghi của hệ thống; số tiền IPN ≠ số tiền Payment → từ chối (HTTP 400), Payment **giữ PENDING**, ghi log `payments` mức error để đối soát thủ công.
- Lỗi xử lý nội bộ → rollback, trả HTTP 500 để MoMo gửi lại; không lộ chi tiết lỗi.
- Thanh toán về muộn khi đơn đã hủy/Payment đã hết hạn → vẫn ghi nhận SUCCEEDED, đồng thời tạo nghĩa vụ hoàn tiền `OVERPAYMENT` (xem payment-lifecycle).
- Secret/accessKey/signature không lưu vào `request_payload`/`response_payload`.

## 5. Mã kết quả (`resultCode`)

| Mã | Xử lý |
|---|---|
| 0 | Thành công |
| 1005 | Hết hạn → EXPIRED |
| 1001, 1002, 1003, 1004, 1006 | Thất bại/bị hủy → FAILED |
| 9000, 7000, 7002, 1000 và mã khác chưa biết | Đang xử lý → **không** đổi trạng thái |

## 6. Phản hồi cho MoMo

HTTP 204 khi đã nhận (kể cả trùng); 400 khi từ chối; 500 khi lỗi nội bộ.

## 7. Kiểm thử

`tests/Feature/PaymentGateway/OnlineGatewayPaymentTest.php` (+ trait `PaymentGatewayFakes`): tạo giao dịch ký đúng, IPN thành công/thất bại, chữ ký sai, trùng IPN, lệch số tiền, timeout/từ chối khi tạo, truy vấn khi timeout, hết hạn, thanh toán muộn → hoàn tiền, trang return không đổi trạng thái.

## 8. Nguồn tham khảo & phần CHƯA XÁC MINH

Nguồn: developers.momo.vn/v3/docs/payment/api/wallet/onetime/ ; .../payment-api/init/ ; .../payment-api/query/ (chỉ đọc được qua tìm kiếm, không tải được trang).

- **UNVERIFIED**: danh sách trường chính xác của chuỗi ký IPN (tài liệu có thể dùng bộ ngắn hơn; nếu MoMo sandbox từ chối, chỉnh `IPN_FIELDS` trong `MomoGateway`).
- **UNVERIFIED**: bảng `resultCode` đầy đủ (chỉ các mã ở §5 được xử lý; mã lạ coi là chưa kết thúc).
- **UNVERIFIED**: HTTP 204 là phản hồi IPN mong muốn; endpoint production và việc MoMo có ký phản hồi create/query (hiện không kiểm tra chữ ký phản hồi, chỉ dựa TLS).
- Chưa thử với tài khoản sandbox thật: cần operator cấu hình khóa và chạy thử một giao dịch sandbox trước khi bật production.
