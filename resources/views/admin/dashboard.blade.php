<x-layouts.admin title="Bảng điều khiển" :breadcrumbs="[['label' => 'Tổng quan']]">
    <div class="row row-cards">
        <div class="col-12">
            <x-admin.card title="Xin chào, {{ $adminName }}">
                <p class="text-secondary mb-0">
                    @if ($isSuperAdmin)
                        Bạn đang đăng nhập với quyền <strong>Super Admin</strong> (toàn quyền hệ thống).
                    @else
                        Bạn đang đăng nhập vào hệ thống quản trị cửa hàng.
                    @endif
                </p>
            </x-admin.card>
        </div>
    </div>
</x-layouts.admin>
