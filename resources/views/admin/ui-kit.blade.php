{{-- Developer preview of the back-office layout and shared components (local/testing only). --}}
<x-layouts.admin title="Bộ giao diện quản trị" pretitle="Dành cho lập trình viên" :breadcrumbs="[['label' => 'Hệ thống', 'url' => '#'], ['label' => 'Bộ giao diện']]">
    <x-slot:actions>
        <x-admin.button variant="outline" icon="ti-download">Xuất Excel</x-admin.button>
        <x-admin.button icon="ti-plus" data-bs-toggle="modal" data-bs-target="#demo-modal">Thêm mới</x-admin.button>
    </x-slot:actions>

    <x-admin.alert type="success" dismissible>Đã lưu thay đổi.</x-admin.alert>
    <x-admin.alert type="error" title="Không thể chuyển đổi đơn vị">Thùng: còn 0. Cùng sản phẩm ở đơn vị khác: 60 lon.</x-admin.alert>
    <x-admin.alert type="warning">Có 3 lô hàng sắp hết hạn.</x-admin.alert>
    <x-admin.alert type="info">Thời gian hiển thị theo múi giờ cửa hàng: @datetime(now())</x-admin.alert>

    <div class="row row-cards">
        <div class="col-lg-5">
            <x-admin.card title="Biểu mẫu">
                <form onsubmit="return false">
                    <x-admin.input name="demo_name" label="Tên sản phẩm" required />
                    <x-admin.input name="demo_factor" label="Hệ số quy đổi" type="number" value="24" hint="Số nguyên dương, ví dụ 1 thùng = 24 lon." />
                    <x-admin.select name="demo_group" label="Nhóm khách hàng" :options="['RETAIL' => 'Khách lẻ', 'WHOLESALE' => 'Khách sỉ']" placeholder="-- Chọn --" />
                    <x-admin.textarea name="demo_note" label="Ghi chú" rows="3" />
                    <div class="mb-3">
                        <x-admin.checkbox name="demo_active" label="Đang hoạt động" switch checked />
                        <x-admin.checkbox name="demo_credit" label="Cho phép mua nợ" />
                    </div>
                </form>
                <x-slot:footer>
                    <div class="btn-list justify-content-end">
                        <x-admin.button variant="ghost">Hủy</x-admin.button>
                        <x-admin.button type="submit">Lưu</x-admin.button>
                    </div>
                </x-slot:footer>
            </x-admin.card>
        </div>

        <div class="col-lg-7">
            <x-admin.card title="Bảng dữ liệu">
                <x-slot:actions>
                    <x-admin.button variant="outline" size="sm" icon="ti-filter">Lọc</x-admin.button>
                </x-slot:actions>
                <x-slot:flush>
                    <x-admin.table :headers="['Mã đơn', 'Khách hàng', 'Trạng thái', ['label' => 'Tổng tiền', 'numeric' => true], ['label' => '', 'width' => '1%']]">
                        <tr>
                            <td>ON-261205-0001</td><td>Nguyễn Văn An</td>
                            <td><span class="badge bg-green-lt">Hoàn tất</span></td>
                            <td class="is-numeric">@money(1320000)</td>
                            <td><x-admin.button variant="ghost" size="sm">Xem</x-admin.button></td>
                        </tr>
                        <tr>
                            <td>POS-261205-0007</td><td>Khách lẻ</td>
                            <td><span class="badge bg-yellow-lt">Còn nợ</span></td>
                            <td class="is-numeric">@money(245000)</td>
                            <td><x-admin.button variant="ghost" size="sm">Xem</x-admin.button></td>
                        </tr>
                    </x-admin.table>
                </x-slot:flush>
            </x-admin.card>

            <x-admin.card title="Bảng rỗng" class="mt-3">
                <x-slot:flush>
                    <x-admin.table :headers="['Mã phiếu', 'Ngày', 'Người tạo']" empty />
                </x-slot:flush>
            </x-admin.card>

            <x-admin.card title="Nút bấm" class="mt-3">
                <div class="btn-list">
                    <x-admin.button>Chính</x-admin.button>
                    <x-admin.button variant="secondary">Phụ</x-admin.button>
                    <x-admin.button variant="outline">Viền</x-admin.button>
                    <x-admin.button variant="ghost">Mờ</x-admin.button>
                    <x-admin.button variant="danger" icon="ti-trash">Xóa</x-admin.button>
                    <x-admin.button size="sm">Nhỏ</x-admin.button>
                </div>
            </x-admin.card>
        </div>
    </div>

    @push('modals')
        <x-admin.modal id="demo-modal" title="Thêm mới">
            <x-admin.input name="demo_modal_name" label="Tên" required />
            <x-slot:footer>
                <x-admin.button variant="ghost" data-bs-dismiss="modal">Đóng</x-admin.button>
                <x-admin.button>Lưu</x-admin.button>
            </x-slot:footer>
        </x-admin.modal>
    @endpush
</x-layouts.admin>
