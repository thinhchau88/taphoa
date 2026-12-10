<?php

namespace Database\Seeders;

use App\Modules\Setting\Contracts\SettingReader;
use App\Modules\Setting\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    /**
     * Initial system settings. Only missing keys are inserted, so values
     * changed by staff are never overwritten by a re-run.
     *
     * Values marked "mặc định đề xuất" are the proposed defaults from the
     * Phase 1 open decisions and are meant to be reviewed by the owner.
     *
     * @var list<array{0: string, 1: string, 2: string|null, 3: string, 4: string}>
     */
    private const DEFAULTS = [
        // group, key, value, type, description
        ['store', 'name', 'Tạp Hóa', Setting::TYPE_STRING, 'Tên cửa hàng hiển thị trên website và hóa đơn (tạm thời, chờ tên chính thức).'],
        ['store', 'phone', null, Setting::TYPE_STRING, 'Số điện thoại cửa hàng.'],
        ['store', 'email', null, Setting::TYPE_STRING, 'Email liên hệ của cửa hàng.'],
        ['store', 'address', null, Setting::TYPE_STRING, 'Địa chỉ cửa hàng.'],
        ['store', 'tax_code', null, Setting::TYPE_STRING, 'Mã số thuế.'],
        ['store', 'announcement', null, Setting::TYPE_STRING, 'Dòng thông báo trên đầu website; để trống để ẩn.'],

        ['order', 'gateway_payment_timeout_minutes', '30', Setting::TYPE_INT, 'Thời gian chờ thanh toán qua cổng trước khi tự hủy đơn (mặc định đề xuất).'],
        ['order', 'return_window_days', '3', Setting::TYPE_INT, 'Số ngày cho phép đổi trả sau khi hoàn tất đơn (mặc định đề xuất).'],

        ['shipping', 'flat_fee', '0', Setting::TYPE_DECIMAL, 'Phí giao hàng cố định (VND).'],
        ['shipping', 'free_threshold', null, Setting::TYPE_DECIMAL, 'Giá trị đơn hàng được miễn phí giao hàng; để trống nếu không áp dụng.'],
        ['shipping', 'pickup_enabled', '1', Setting::TYPE_BOOL, 'Cho phép khách nhận hàng tại cửa hàng.'],

        ['inventory', 'low_stock_threshold', '10', Setting::TYPE_INT, 'Ngưỡng cảnh báo sắp hết hàng mặc định, tính theo đơn vị đối chiếu.'],
        ['inventory', 'near_expiry_warning_days', '30', Setting::TYPE_INT, 'Cảnh báo lô hàng sắp hết hạn trước số ngày này.'],

        ['bank', 'enabled', '1', Setting::TYPE_BOOL, 'Cho phép khách chọn chuyển khoản ngân hàng.'],
        ['bank', 'bank_name', null, Setting::TYPE_STRING, 'Tên ngân hàng nhận chuyển khoản.'],
        ['bank', 'bank_bin', null, Setting::TYPE_STRING, 'Mã BIN ngân hàng (dùng tạo mã VietQR).'],
        ['bank', 'account_number', null, Setting::TYPE_STRING, 'Số tài khoản nhận chuyển khoản.'],
        ['bank', 'account_name', null, Setting::TYPE_STRING, 'Tên chủ tài khoản.'],
        ['bank', 'transfer_prefix', 'TH', Setting::TYPE_STRING, 'Tiền tố của nội dung chuyển khoản (đứng trước mã đơn).'],

        ['notification', 'email_enabled', '1', Setting::TYPE_BOOL, 'Bật gửi thông báo qua email.'],
        ['notification', 'admin_emails', null, Setting::TYPE_STRING, 'Email nhận thông báo quản trị, cách nhau bằng dấu phẩy.'],
        ['notification', 'zalo_enabled', '0', Setting::TYPE_BOOL, 'Bật gửi thông báo qua Zalo (cần OA và template ZNS đã được duyệt).'],
        ['notification', 'admin_zalo_phones', null, Setting::TYPE_STRING, 'Số điện thoại Zalo nhận thông báo quản trị, cách nhau bằng dấu phẩy.'],
        ['notification', 'zalo_template_order_paid', null, Setting::TYPE_STRING, 'ID template ZNS "đơn hàng đã thanh toán" (đã được Zalo duyệt).'],
        ['notification', 'zalo_template_order_status', null, Setting::TYPE_STRING, 'ID template ZNS "cập nhật trạng thái đơn hàng".'],
        ['notification', 'zalo_template_payment', null, Setting::TYPE_STRING, 'ID template ZNS "xác nhận thanh toán".'],
        ['notification', 'customer_email_enabled', '1', Setting::TYPE_BOOL, 'Gửi email xác nhận/cập nhật đơn cho khách hàng.'],
        ['notification', 'stock_alert_digest_enabled', '1', Setting::TYPE_BOOL, 'Gửi email tổng hợp cảnh báo tồn kho và hạn dùng hằng ngày.'],

        ['receipt', 'footer', 'Cảm ơn quý khách!', Setting::TYPE_STRING, 'Dòng chữ cuối hóa đơn bán hàng.'],
    ];

    public function run(SettingReader $settings): void
    {
        foreach (self::DEFAULTS as [$group, $key, $value, $type, $description]) {
            Setting::query()->firstOrCreate(
                ['group' => $group, 'key' => $key],
                ['value' => $value, 'type' => $type, 'is_encrypted' => false, 'description' => $description],
            );
        }

        $settings->flush();
    }
}
