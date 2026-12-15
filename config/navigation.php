<?php

/*
|--------------------------------------------------------------------------
| Navigation structure
|--------------------------------------------------------------------------
| Declares the menus of the admin area and the static links of the
| storefront. An entry whose route does not exist yet is rendered as a
| disabled item, so the structure is visible before the modules are built.
| `permission` is the permission code that will guard the entry once RBAC
| exists; it is not enforced in this phase.
*/

return [

    'admin' => [
        [
            'label' => 'Tổng quan',
            'items' => [
                ['label' => 'Bảng điều khiển', 'icon' => 'ti ti-layout-dashboard', 'route' => 'admin.dashboard', 'permission' => null],
                ['label' => 'Bán tại quầy (POS)', 'icon' => 'ti ti-device-desktop', 'route' => 'pos.index', 'permission' => 'pos.sell'],
            ],
        ],
        [
            'label' => 'Bán hàng',
            'items' => [
                ['label' => 'Đơn hàng', 'icon' => 'ti ti-shopping-cart', 'route' => 'admin.orders.index', 'permission' => 'order.view'],
                ['label' => 'Khách hàng', 'icon' => 'ti ti-users', 'route' => 'admin.customers.index', 'permission' => 'customer.view'],
                ['label' => 'Nhóm khách hàng', 'icon' => 'ti ti-users-group', 'route' => 'admin.customer-groups.index', 'permission' => 'customer.view'],
                ['label' => 'Bảng giá', 'icon' => 'ti ti-currency-dong', 'route' => 'admin.price-lists.index', 'permission' => 'pricing.view'],
                ['label' => 'Khuyến mãi', 'icon' => 'ti ti-discount-2', 'route' => 'admin.promotions.index', 'permission' => 'promotion.view'],
                ['label' => 'Giảm giá sản phẩm', 'icon' => 'ti ti-tag-starred', 'route' => 'admin.product-discounts.index', 'permission' => 'promotion.manage'],
            ],
        ],
        [
            'label' => 'Hàng hóa',
            'items' => [
                ['label' => 'Danh mục', 'icon' => 'ti ti-category', 'route' => 'admin.categories.index', 'permission' => 'category.view'],
                ['label' => 'Thương hiệu', 'icon' => 'ti ti-tag', 'route' => 'admin.brands.index', 'permission' => 'brand.view'],
                ['label' => 'Sản phẩm', 'icon' => 'ti ti-package', 'route' => 'admin.products.index', 'permission' => 'products.view'],
                ['label' => 'Thuộc tính', 'icon' => 'ti ti-list-details', 'route' => 'admin.attributes.index', 'permission' => 'products.view'],
                ['label' => 'Đơn vị tính', 'icon' => 'ti ti-ruler-2', 'route' => 'admin.units.index', 'permission' => 'products.view'],
            ],
        ],
        [
            'label' => 'Kho & mua hàng',
            'items' => [
                ['label' => 'Tồn kho', 'icon' => 'ti ti-building-warehouse', 'route' => 'admin.inventory.index', 'permission' => 'inventory.view'],
                ['label' => 'Lô hàng & HSD', 'icon' => 'ti ti-layers-subtract', 'route' => 'admin.inventory.batches', 'permission' => 'inventory.view'],
                ['label' => 'Nhập hàng', 'icon' => 'ti ti-truck-delivery', 'route' => 'admin.goods-receipts.index', 'permission' => 'inventory.receipt.create'],
                ['label' => 'Điều chỉnh kho', 'icon' => 'ti ti-adjustments', 'route' => 'admin.stock-adjustments.index', 'permission' => 'inventory.adjust.create'],
                ['label' => 'Lịch sử kho', 'icon' => 'ti ti-history', 'route' => 'admin.inventory.transactions', 'permission' => 'inventory.view'],
                ['label' => 'Cảnh báo kho', 'icon' => 'ti ti-alert-triangle', 'route' => 'admin.inventory.alerts', 'permission' => 'inventory.view'],
                ['label' => 'Chuyển đổi đơn vị', 'icon' => 'ti ti-arrows-exchange', 'route' => 'admin.stock-conversions.index', 'permission' => 'inventory.convert'],
                ['label' => 'Nhà cung cấp', 'icon' => 'ti ti-building-store', 'route' => 'admin.suppliers.index', 'permission' => 'purchase.view'],
                ['label' => 'Đơn mua hàng', 'icon' => 'ti ti-file-invoice', 'route' => 'admin.purchase-orders.index', 'permission' => 'purchase.view'],
            ],
        ],
        [
            'label' => 'Tài chính',
            'items' => [
                ['label' => 'Thanh toán', 'icon' => 'ti ti-cash', 'route' => 'admin.payments.index', 'permission' => 'payment.view'],
                ['label' => 'Chuyển khoản ngân hàng', 'icon' => 'ti ti-building-bank', 'route' => 'admin.bank-transactions.index', 'permission' => 'payment.view'],
                ['label' => 'Công nợ khách hàng', 'icon' => 'ti ti-receipt-2', 'route' => 'admin.credit.index', 'permission' => 'credit.view'],
                ['label' => 'Báo cáo', 'icon' => 'ti ti-chart-bar', 'route' => 'admin.reports.index', 'permission' => 'report.view'],
            ],
        ],
        [
            'label' => 'Nội dung & hệ thống',
            'items' => [
                ['label' => 'Nhật ký thông báo', 'icon' => 'ti ti-bell', 'route' => 'admin.notifications.index', 'permission' => 'notification.view'],
                ['label' => 'Slider & banner', 'icon' => 'ti ti-photo', 'route' => 'admin.sliders.index', 'permission' => 'slider.view'],
                ['label' => 'Nhân viên', 'icon' => 'ti ti-user-shield', 'route' => 'admin.admins.index', 'permission' => 'admin.view'],
                ['label' => 'Vai trò & phân quyền', 'icon' => 'ti ti-shield-lock', 'route' => 'admin.roles.index', 'permission' => 'role.view'],
                ['label' => 'Cài đặt', 'icon' => 'ti ti-settings', 'route' => 'admin.settings.index', 'permission' => 'setting.view'],
            ],
        ],
    ],

    'storefront' => [
        // Thin bar above the header.
        'utility' => [
            ['label' => 'Giới thiệu', 'route' => 'pages.about'],
            ['label' => 'Câu hỏi thường gặp', 'route' => 'pages.faq'],
            ['label' => 'Tra cứu đơn hàng', 'route' => 'orders.track'],
            ['label' => 'Liên hệ', 'route' => 'pages.contact'],
        ],
        // Main menu. Category entries are added by the Category module later.
        'primary' => [
            ['label' => 'Trang chủ', 'route' => 'home'],
            ['label' => 'Sản phẩm', 'route' => 'products.index'],
            ['label' => 'Khuyến mãi', 'route' => 'promotions.index'],
            ['label' => 'Liên hệ', 'route' => 'pages.contact'],
        ],
        'footer' => [
            [
                'label' => 'Về cửa hàng',
                'items' => [
                    ['label' => 'Giới thiệu', 'route' => 'pages.about'],
                    ['label' => 'Liên hệ', 'route' => 'pages.contact'],
                ],
            ],
            [
                'label' => 'Hỗ trợ khách hàng',
                'items' => [
                    ['label' => 'Đơn hàng của tôi', 'route' => 'account.orders.index'],
                    ['label' => 'Chính sách giao hàng', 'route' => 'pages.shipping'],
                    ['label' => 'Chính sách đổi trả', 'route' => 'pages.returns'],
                    ['label' => 'Câu hỏi thường gặp', 'route' => 'pages.faq'],
                ],
            ],
            [
                'label' => 'Tài khoản',
                'items' => [
                    ['label' => 'Đăng nhập', 'route' => 'login'],
                    ['label' => 'Đăng ký', 'route' => 'register'],
                    ['label' => 'Tra cứu đơn hàng', 'route' => 'orders.track'],
                ],
            ],
        ],
    ],

];
