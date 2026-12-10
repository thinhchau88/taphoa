<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Role\Models\Permission;
use App\Modules\Role\Models\Role;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolePermissionSeeder extends Seeder
{
    /** Permissions added in Phase 10, topped up on databases seeded earlier. */
    private const PHASE_10_GRANTS = [
        Role::CODE_MANAGER => ['payment.confirm_transfer', 'notification.view', 'notification.manage', 'promotion.manage', 'report.export', 'report.financial', 'slider.manage', 'setting.view'],
        Role::CODE_ACCOUNTANT => ['report.export', 'report.financial', 'payment.confirm_transfer', 'notification.view'],
    ];

    public function run(): void
    {
        $now = app(BusinessTime::class)->now();

        $permissions = [
            // Admin & Role
            ['code' => 'admin.view', 'module' => 'admin', 'name' => 'Xem nhân viên'],
            ['code' => 'admin.create', 'module' => 'admin', 'name' => 'Tạo nhân viên'],
            ['code' => 'admin.update', 'module' => 'admin', 'name' => 'Cập nhật nhân viên'],
            ['code' => 'admin.assign_roles', 'module' => 'admin', 'name' => 'Gán vai trò cho nhân viên'],
            ['code' => 'role.view', 'module' => 'role', 'name' => 'Xem vai trò & quyền'],
            ['code' => 'role.manage', 'module' => 'role', 'name' => 'Quản lý vai trò & phân quyền'],

            // Customer
            ['code' => 'customer.view', 'module' => 'customer', 'name' => 'Xem khách hàng'],
            ['code' => 'customer.update', 'module' => 'customer', 'name' => 'Cập nhật khách hàng'],
            ['code' => 'customer.change_group', 'module' => 'customer', 'name' => 'Chuyển nhóm khách hàng'],
            ['code' => 'customers.manage', 'module' => 'customer', 'name' => 'Quản lý toàn bộ khách hàng'],

            // Catalog & Pricing
            ['code' => 'category.view', 'module' => 'category', 'name' => 'Xem danh mục'],
            ['code' => 'category.manage', 'module' => 'category', 'name' => 'Quản lý danh mục'],
            ['code' => 'brand.view', 'module' => 'brand', 'name' => 'Xem thương hiệu'],
            ['code' => 'brand.manage', 'module' => 'brand', 'name' => 'Quản lý thương hiệu'],
            ['code' => 'product.view', 'module' => 'product', 'name' => 'Xem sản phẩm'],
            ['code' => 'products.view', 'module' => 'product', 'name' => 'Xem danh sách sản phẩm'],
            ['code' => 'products.create', 'module' => 'product', 'name' => 'Tạo sản phẩm'],
            ['code' => 'products.update', 'module' => 'product', 'name' => 'Cập nhật sản phẩm'],
            ['code' => 'pricing.view', 'module' => 'pricing', 'name' => 'Xem bảng giá'],
            ['code' => 'pricing.manage', 'module' => 'pricing', 'name' => 'Quản lý bảng giá'],
            ['code' => 'promotion.view', 'module' => 'promotion', 'name' => 'Xem khuyến mãi'],
            ['code' => 'promotion.manage', 'module' => 'promotion', 'name' => 'Quản lý khuyến mãi'],

            // Inventory & Purchasing
            ['code' => 'inventory.view', 'module' => 'inventory', 'name' => 'Xem tồn kho'],
            ['code' => 'inventory.receipt.create', 'module' => 'inventory', 'name' => 'Tạo phiếu nhập kho'],
            ['code' => 'inventory.receipt.post', 'module' => 'inventory', 'name' => 'Ghi sổ nhập kho'],
            ['code' => 'inventory.adjust.create', 'module' => 'inventory', 'name' => 'Tạo phiếu điều chỉnh kho'],
            ['code' => 'inventory.adjust.post', 'module' => 'inventory', 'name' => 'Xác nhận điều chỉnh kho'],
            ['code' => 'inventory.convert', 'module' => 'inventory', 'name' => 'Chuyển đổi đơn vị tồn kho'],
            ['code' => 'purchase.view', 'module' => 'supplier', 'name' => 'Xem nhà cung cấp & đơn mua'],
            ['code' => 'purchase.manage', 'module' => 'supplier', 'name' => 'Quản lý nhà cung cấp & đơn mua'],

            // Orders, Payments, Credit, POS
            ['code' => 'order.view', 'module' => 'order', 'name' => 'Xem đơn hàng'],
            ['code' => 'orders.view', 'module' => 'order', 'name' => 'Xem danh sách đơn hàng'],
            ['code' => 'orders.update', 'module' => 'order', 'name' => 'Cập nhật đơn hàng'],
            ['code' => 'order.confirm', 'module' => 'order', 'name' => 'Xác nhận đơn hàng'],
            ['code' => 'order.process', 'module' => 'order', 'name' => 'Xử lý / đóng gói đơn hàng'],
            ['code' => 'order.ship', 'module' => 'order', 'name' => 'Giao hàng / xuất kho đơn hàng'],
            ['code' => 'order.complete', 'module' => 'order', 'name' => 'Hoàn tất đơn hàng'],
            ['code' => 'order.cancel', 'module' => 'order', 'name' => 'Hủy đơn hàng'],
            ['code' => 'payment.view', 'module' => 'payment', 'name' => 'Xem thanh toán'],
            ['code' => 'payment.record', 'module' => 'payment', 'name' => 'Ghi nhận thanh toán'],
            ['code' => 'payment.confirm_transfer', 'module' => 'payment', 'name' => 'Xác nhận chuyển khoản ngân hàng'],
            ['code' => 'notification.view', 'module' => 'notification', 'name' => 'Xem nhật ký thông báo'],
            ['code' => 'notification.manage', 'module' => 'notification', 'name' => 'Gửi lại / quản lý thông báo'],
            ['code' => 'payment.refund', 'module' => 'payment', 'name' => 'Hoàn tiền đơn hàng'],
            ['code' => 'credit.view', 'module' => 'credit', 'name' => 'Xem công nợ'],
            ['code' => 'credit.manage', 'module' => 'credit', 'name' => 'Quản lý công nợ'],
            ['code' => 'credit.enable_customer', 'module' => 'credit', 'name' => 'Bật/tắt công nợ khách hàng'],
            ['code' => 'credit.record_payment', 'module' => 'credit', 'name' => 'Thu nợ khách hàng'],
            ['code' => 'credit.adjust', 'module' => 'credit', 'name' => 'Điều chỉnh công nợ'],
            ['code' => 'credit.reverse', 'module' => 'credit', 'name' => 'Đảo bút toán công nợ'],
            ['code' => 'credit.write_off', 'module' => 'credit', 'name' => 'Xóa nợ khó đòi'],
            ['code' => 'pos.sell', 'module' => 'pos', 'name' => 'Bán hàng tại quầy (POS)'],
            ['code' => 'pos.discount', 'module' => 'pos', 'name' => 'Giảm giá thủ công tại quầy (POS)'],

            // Reports, Slider, Setting
            ['code' => 'report.view', 'module' => 'report', 'name' => 'Xem báo cáo'],
            ['code' => 'reports.view', 'module' => 'report', 'name' => 'Xem báo cáo tổng hợp'],
            ['code' => 'report.export', 'module' => 'report', 'name' => 'Xuất dữ liệu báo cáo (CSV)'],
            ['code' => 'report.financial', 'module' => 'report', 'name' => 'Xem báo cáo tài chính (doanh thu, lợi nhuận, giá vốn)'],
            ['code' => 'slider.view', 'module' => 'slider', 'name' => 'Xem slider & banner'],
            ['code' => 'slider.manage', 'module' => 'slider', 'name' => 'Quản lý slider, banner & nội dung nổi bật'],
            ['code' => 'setting.view', 'module' => 'setting', 'name' => 'Xem cài đặt'],
            ['code' => 'setting.manage', 'module' => 'setting', 'name' => 'Chỉnh sửa cài đặt'],
        ];

        $permissionIdsByCode = [];

        foreach ($permissions as $item) {
            $permission = Permission::query()->firstOrCreate(
                ['code' => $item['code']],
                [
                    'module' => $item['module'],
                    'name' => $item['name'],
                    'description' => null,
                ],
            );

            $permissionIdsByCode[$permission->code] = $permission->id;
        }

        $roles = [
            [
                'code' => Role::CODE_SUPER_ADMIN,
                'name' => 'Super Admin',
                'description' => 'Toàn quyền quản trị hệ thống.',
                'is_system' => true,
                'permissions' => array_keys($permissionIdsByCode),
            ],
            [
                'code' => Role::CODE_MANAGER,
                'name' => 'Quản lý cửa hàng',
                'description' => 'Điều hành bán hàng, sản phẩm, khách hàng, tồn kho và báo cáo.',
                'is_system' => true,
                'permissions' => [
                    'customer.view', 'customer.update', 'customer.change_group', 'customers.manage',
                    'category.view', 'category.manage', 'brand.view', 'brand.manage',
                    'product.view', 'products.view', 'products.create', 'products.update',
                    'pricing.view', 'pricing.manage', 'promotion.view', 'promotion.manage',
                    'inventory.view', 'inventory.receipt.create', 'inventory.receipt.post', 'inventory.adjust.create', 'inventory.adjust.post', 'inventory.convert', 'purchase.view', 'purchase.manage',
                    'order.view', 'orders.view', 'orders.update', 'order.confirm', 'order.process', 'order.ship', 'order.complete', 'order.cancel',
                    'payment.view', 'payment.record', 'payment.refund', 'payment.confirm_transfer', 'notification.view', 'notification.manage',
                    'credit.view', 'credit.manage', 'credit.enable_customer', 'credit.record_payment', 'credit.adjust', 'credit.reverse', 'credit.write_off',
                    'pos.sell', 'pos.discount',
                    'report.view', 'reports.view', 'report.export', 'report.financial', 'slider.view', 'slider.manage', 'setting.view',
                ],
            ],
            [
                'code' => Role::CODE_CASHIER,
                'name' => 'Thu ngân',
                'description' => 'Bán hàng tại quầy POS và xem đơn hàng, khách hàng.',
                'is_system' => true,
                'permissions' => [
                    'customer.view', 'product.view', 'products.view', 'order.view', 'orders.view', 'payment.view', 'pos.sell',
                ],
            ],
            [
                'code' => Role::CODE_WAREHOUSE,
                'name' => 'Thủ kho',
                'description' => 'Quản lý nhập kho, tồn kho và chuyển đổi đơn vị.',
                'is_system' => true,
                'permissions' => [
                    'product.view', 'products.view', 'inventory.view', 'inventory.receipt.create', 'inventory.receipt.post', 'inventory.adjust.create', 'inventory.adjust.post', 'inventory.convert', 'purchase.view', 'purchase.manage',
                ],
            ],
            [
                'code' => Role::CODE_ACCOUNTANT,
                'name' => 'Kế toán',
                'description' => 'Theo dõi thanh toán, công nợ và báo cáo tài chính.',
                'is_system' => true,
                'permissions' => [
                    'customer.view', 'order.view', 'orders.view', 'payment.view', 'credit.view', 'credit.manage', 'report.view', 'reports.view', 'report.export', 'report.financial', 'payment.confirm_transfer', 'notification.view',
                ],
            ],
        ];

        foreach ($roles as $roleDef) {
            $role = Role::query()->firstOrCreate(
                ['code' => $roleDef['code']],
                [
                    'name' => $roleDef['name'],
                    'description' => $roleDef['description'],
                    'is_system' => $roleDef['is_system'],
                ],
            );

            // Only seed permissions when the role has none yet, so admin edits are preserved.
            $hasPermissions = DB::table('role_permissions')->where('role_id', $role->id)->exists();
            if (! $hasPermissions) {
                $rows = [];
                foreach ($roleDef['permissions'] as $code) {
                    if (isset($permissionIdsByCode[$code])) {
                        $rows[] = [
                            'role_id' => $role->id,
                            'permission_id' => $permissionIdsByCode[$code],
                            'created_at' => $now,
                        ];
                    }
                }

                if ($rows !== []) {
                    DB::table('role_permissions')->insert($rows);
                }
            } else {
                // Roles that already exist keep their edits; only grants introduced in Phase 10
                // are added when missing (never removed).
                foreach (self::PHASE_10_GRANTS[$roleDef['code']] ?? [] as $code) {
                    if (isset($permissionIdsByCode[$code])) {
                        DB::table('role_permissions')->insertOrIgnore([
                            'role_id' => $role->id,
                            'permission_id' => $permissionIdsByCode[$code],
                            'created_at' => $now,
                        ]);
                    }
                }
            }
        }
    }
}
