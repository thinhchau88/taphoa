# Tích hợp ZaloPay (Phase 11)

Cổng ZaloPay Gateway v2 cho đơn hàng online. Mã nguồn: `app/Modules/Payment/Gateways/ZaloPayGateway.php`. Quy trình chung: `docs/payment-lifecycle.md` §4 và `docs/momo-integration.md`.

> Chỉ dùng sandbox (`https://sb-openapi.zalopay.vn`) khi phát triển. Test tự động dùng `Http::fake()`; không có giao dịch tiền thật.

## 1. Cấu hình

| Biến | Ý nghĩa |
|---|---|
| `ZALOPAY_APP_ID` | app_id |
| `ZALOPAY_KEY1` | Khóa ký yêu cầu tạo/truy vấn đơn |
| `ZALOPAY_KEY2` | Khóa xác minh callback — không commit |
| `ZALOPAY_ENDPOINT` | Mặc định `https://sb-openapi.zalopay.vn`; production: `https://openapi.zalopay.vn` |
| `ZALOPAY_TIMEOUT` | Timeout HTTP giây |

Chưa đủ `app_id`, `key1`, `key2`, `endpoint` → ZaloPay bị ẩn ở checkout. Đăng ký callback URL trên cổng ZaloPay: `https://<domain>/webhooks/payments/zalopay/ipn` (URL cũng được gửi kèm `callback_url` mỗi đơn).

## 2. Luồng

1. Tạo `Payment` PENDING (15 phút). `app_trans_id = yymmdd_<mã>` (ngày theo GMT+7, phần sau lấy từ mã tham chiếu đã bỏ ký tự đặc biệt); giá trị này lưu làm `merchant_ref`.
2. `POST {endpoint}/v2/create` (form), ký MAC bằng key1: `HMAC-SHA256(app_id|app_trans_id|app_user|amount|app_time|embed_data|item, key1)`. Trả `order_url` → chuyển khách sang ZaloPay; `embed_data.redirecturl` là trang quay lại (chỉ hiển thị).
3. ZaloPay gọi callback `POST /webhooks/payments/zalopay/ipn` với `data` (chuỗi JSON) và `mac`. Xác minh `HMAC-SHA256(data, key2)` trên **chuỗi `data` gốc**, so sánh bằng `hash_equals`.
4. Mất callback → `payments:query-pending` gọi `POST /v2/query` (`mac = HMAC(app_id|app_trans_id|key1, key1)`); `return_code` 1 = thành công, 2 = thất bại, khác = đang xử lý.
5. `payments:expire-pending` giống MoMo.

## 3. Phản hồi callback

Luôn HTTP 200 với JSON `{return_code, return_message}`: `1` = đã nhận (kể cả trùng), `-1` = từ chối (sai MAC/sai số tiền/không rõ giao dịch — ZaloPay không gửi lại), `0` = lỗi nội bộ để ZaloPay gửi lại. Không lộ chi tiết lỗi.

## 4. Bảo mật & chống trùng

Giống MoMo: lưu payload thô + hash unique, chỉ Payment PENDING được đổi, số tiền lấy từ bản ghi nội bộ (lệch → từ chối, giữ PENDING, log để đối soát), thanh toán muộn → SUCCEEDED + nghĩa vụ hoàn tiền `OVERPAYMENT`, không tin trình duyệt, không lưu key/mac trong payload lưu trữ.

## 5. Kiểm thử

Cùng file `tests/Feature/PaymentGateway/OnlineGatewayPaymentTest.php`: ký tạo đơn, callback hợp lệ/trùng/sai MAC/lệch tiền, truy vấn.

## 6. Nguồn & phần CHƯA XÁC MINH

Nguồn: docs.zalopay.vn/docs/specs/order-create ; .../order-query ; docs/developer-tools/knowledge-base/callback ; .../secure-data-transmission (chỉ qua tìm kiếm).

- **UNVERIFIED**: ngữ nghĩa `return_code = 2` của API truy vấn (hiện coi là thất bại), và `3` = đang xử lý.
- **UNVERIFIED**: giới hạn độ dài `app_trans_id` (hiện ≤ 39 ký tự) và việc ZaloPay có gửi callback cho giao dịch thất bại (hiện giả định chỉ gửi khi thành công).
- **UNVERIFIED**: có ký phản hồi create/query hay không (hiện không kiểm tra), tham số hết hạn đơn (`expire_duration_seconds`, mặc định phía ZaloPay 15 phút) — hệ thống tự hết hạn bằng `payments:expire-pending`.
- Chưa chạy với sandbox thật; operator cần cấu hình khóa và thử một giao dịch sandbox trước khi bật production.
