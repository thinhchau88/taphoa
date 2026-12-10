# Tích hợp Email (Phase 11)

Email dùng **Laravel Mail + Queue**. Mọi email gửi qua `App\Modules\Notification` và được ghi vào bảng `notification_logs`.

## Luồng

1. Sự kiện nghiệp vụ (`OrderPlaced`, `OrderPaid`, `OrderStatusChanged`, `OrderCancelled`, `PaymentSucceeded`, `PaymentFailed`, `RefundCreated`, `DebtRepaymentRecorded`) → `DispatchBusinessNotifications` (listener queued, `afterCommit`).
2. `BusinessNotificationBuilder` tạo các `NotificationMessage` (mỗi người nhận / kênh một message).
3. `NotificationService::notify()` ghi `notification_logs` (khoá duy nhất `dedupe_key` → không tạo trùng) rồi dispatch `SendNotificationJob`.
4. Job gọi `deliver()` (có `Cache::lock`, bản ghi đã `SENT` không bao giờ gửi lại) → `EmailChannel` → `NotificationMail` + view `resources/views/emails/*`.
5. Lỗi tạm thời: job retry theo backoff `config/notification.php` (`tries`=5, 30s/2p/10p/30p); hết lượt → `FAILED`. `notifications:retry-failed` (mỗi 15 phút) đưa lại log `FAILED` còn retry được và log `PENDING` bị kẹt.

Lỗi thông báo **không bao giờ** làm hỏng giao dịch bán hàng/thanh toán (mọi exception bị bắt và ghi log).

## Sự kiện → email

| Sự kiện | Người nhận |
|---|---|
| Đơn mới (`OrderPlaced`) | Admin; khách (nếu có email) |
| Đơn **ONLINE** đã thanh toán (`OrderPaid`) | Admin; khách (đơn POS không gửi admin) |
| Đổi trạng thái đơn | Khách (không gửi cho trạng thái huỷ) |
| Huỷ đơn | Admin; khách |
| Thanh toán thành công / thất bại | Khách |
| Cần hoàn tiền (`RefundCreated`) | Admin |
| Trả nợ công nợ | Khách |
| Cảnh báo tồn kho / hạn dùng (`notifications:stock-alerts`, hằng ngày) | Admin (một email tổng hợp) |

## Cấu hình

Biến môi trường (`.env`, không commit): `MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`, `QUEUE_CONNECTION` (production: `database` hoặc `redis`, **không** dùng `sync`).

Cài đặt trong Admin → Cài đặt (nhóm `notification`):

| Khoá | Ý nghĩa |
|---|---|
| `notification.email_enabled` | Bật/tắt toàn bộ email |
| `notification.admin_emails` | Danh sách email admin, ngăn cách bằng dấu phẩy |
| `notification.customer_email_enabled` | Bật/tắt email cho khách |
| `notification.stock_alert_digest_enabled` | Bật/tắt email cảnh báo tồn kho |

Chưa có người nhận hoặc kênh đang tắt → log được ghi với trạng thái `SKIPPED` kèm lý do (không phải lỗi).

## Vận hành

- Chạy worker: `php artisan queue:work --tries=5` (xem `docs/queue-and-scheduler.md`).
- Xem nhật ký: Admin → **Nhật ký thông báo** (`/admin/notifications`, quyền `notification.view`); gửi lại log `FAILED`/`SKIPPED` cần `notification.manage`.
- Mẫu email: `resources/views/emails/` (`_layout`, `_order-summary`, và mỗi loại một view).

## Kiểm thử

`tests/Feature/Notification/*` dùng `Mail::fake()`, `Queue::fake()`; không gửi email thật.
