# Tích hợp Zalo (Phase 11)

## Quyết định

- **Không** dùng tài khoản Zalo cá nhân để gửi tự động (không có API chính thức, vi phạm điều khoản và có thể bị khoá).
- Dùng **Zalo Official Account (OA) + Zalo Notification Service (ZNS)**: gửi tin theo **template đã được Zalo duyệt** tới số điện thoại khách. Cần OA đã xác thực, ứng dụng trên Zalo for Developers được cấp quyền ZNS, và có số dư/hạn mức ZNS.
- Khách phải đồng ý nhận thông báo; chỉ gửi tin giao dịch (đơn hàng, thanh toán).

## Trạng thái: **CHƯA XÁC MINH VỚI TÀI LIỆU CHÍNH THỨC**

Môi trường phát triển không truy cập được tài liệu chính thức (https://developers.zalo.me/docs/zalo-notification-service/ , https://business.zalo.me ). Các chi tiết dưới đây lấy từ nguồn thứ ba và **UNVERIFIED** — phải đối chiếu trước khi chạy thật:

- Host `https://business.openapi.zalo.me`, đường dẫn `/message/template`, header `access_token`, body `phone` (định dạng `84xxxxxxxxx`), `template_id`, `template_data`, `tracking_id`.
- Mã lỗi `-124`/`-216` = access token hết hạn/không hợp lệ (cấu hình `notification.zalo.token_error_codes`); danh sách mã lỗi có thể thử lại (`retryable_error_codes`, đang để trống).
- Làm mới token: `POST https://oauth.zaloapp.com/v4/oa/access_token`, header `secret_key`, form `app_id`, `refresh_token`, `grant_type=refresh_token`; refresh token dùng một lần và xoay vòng (cặp mới lưu trong cache, không ghi DB/log).
- Thời hạn token (access ~25 giờ, refresh ~3 tháng) chỉ là thông tin từ diễn đàn.

Mọi đường dẫn/mã nằm trong `config/services.php` và `config/notification.php`, sửa được mà không đổi code. Nếu thiếu credential, kênh Zalo ghi log `SKIPPED` với lý do — hệ thống vẫn chạy bình thường.

## Cần cấu hình (chưa có trong repo)

Biến môi trường: `ZALO_OA_ID`, `ZALO_APP_ID`, `ZALO_APP_SECRET`, `ZALO_OA_ACCESS_TOKEN`, `ZALO_OA_REFRESH_TOKEN`, `ZALO_API_BASE`, `ZALO_OAUTH_BASE`, `ZALO_TIMEOUT` (xem `.env.example`). Chỉ cần `ZALO_OA_ACCESS_TOKEN`, hoặc bộ `ZALO_OA_REFRESH_TOKEN` + `ZALO_APP_ID` + `ZALO_APP_SECRET` để tự làm mới.

Cài đặt (nhóm `notification`): `zalo_enabled`, `admin_zalo_phones`, `zalo_template_order_paid`, `zalo_template_order_status`, `zalo_template_payment` (ID template đã duyệt).

`config/notification.php` → `zalo.params`: tên tham số của từng template **phải khớp chính xác** template đã đăng ký (ZNS từ chối tham số lạ). Giá trị khả dụng: `order_code, customer_name, customer_phone, amount, status, payment_method, date, reason, store_name`.

## Sự kiện → Zalo

Admin: đơn ONLINE đã thanh toán. Khách: đổi trạng thái, huỷ đơn, thanh toán được xác nhận (cần số điện thoại hợp lệ).

## Độ tin cậy

- Trùng lặp: `dedupe_key` duy nhất + khoá cache + `tracking_id` ổn định gửi kèm.
- Retry: HTTP 429/5xx, timeout, lỗi kết nối → thử lại theo backoff; lỗi nghiệp vụ của Zalo → `FAILED` ngay (không thử lại).
- Token hết hạn: làm mới một lần rồi gửi lại một lần.
- Bí mật: token/secret không ghi vào `notification_logs`, log ứng dụng hay giao diện; phản hồi nhà cung cấp được lọc trước khi lưu.

## Kiểm thử

`Http::fake()` cho thành công, lỗi vĩnh viễn, 5xx rồi thành công, timeout, làm mới token, thiếu cấu hình (`SKIPPED`). Không gọi Zalo thật.
