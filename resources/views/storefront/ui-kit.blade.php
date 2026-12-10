{{-- Developer preview of the storefront design system and shared components (local/testing only). --}}
<x-layouts.storefront title="Bộ giao diện" :breadcrumbs="[['label' => 'Tài khoản', 'url' => '#'], ['label' => 'Bộ giao diện']]">
    <h1 class="page-title">Bộ giao diện website</h1>

    <section class="kit-section">
        <h2>Màu sắc</h2>
        <div class="kit-row">
            @foreach (['primary' => '#064c50', 'accent' => '#bdeb69', 'danger' => '#f43f5e', 'success' => '#15803d', 'rating' => '#eab308', 'text' => '#212529', 'surface-input' => '#f3f4f6', 'surface-soft' => '#f9fafb', 'border' => '#e5e7eb'] as $name => $hex)
                <div class="kit-swatch">
                    <div class="kit-swatch__color" style="background: {{ $hex }}"></div>
                    <div class="kit-swatch__name">{{ $name }}<br>{{ $hex }}</div>
                </div>
            @endforeach
        </div>
    </section>

    <section class="kit-section">
        <h2>Chữ và giá tiền</h2>
        <h1>Tiêu đề cấp 1 – Sữa đặc Ông Thọ</h1>
        <h2>Tiêu đề cấp 2 – Nước giải khát</h2>
        <h3>Tiêu đề cấp 3 – Bánh kẹo</h3>
        <p>Đoạn văn mẫu với đầy đủ dấu tiếng Việt: ă â đ ê ô ơ ư, ắ ằ ẳ ẵ ặ, ế ề ể ễ ệ, ố ồ ổ ỗ ộ, ứ ừ ử ữ ự.</p>
        <p><span class="price">@money(74000)</span><span class="price price--old">@money(129000)</span></p>
        <p class="text-muted">Thời gian hiển thị theo múi giờ cửa hàng: @datetime(now())</p>
    </section>

    <section class="kit-section">
        <h2>Nút bấm</h2>
        <div class="kit-row">
            <x-storefront.button>Thêm vào giỏ</x-storefront.button>
            <x-storefront.button variant="secondary">Xóa tất cả</x-storefront.button>
            <x-storefront.button variant="dark">Áp dụng mã</x-storefront.button>
            <x-storefront.button variant="outline" icon="ti-heart">Yêu thích</x-storefront.button>
            <x-storefront.button variant="danger">Hủy đơn</x-storefront.button>
            <x-storefront.button size="sm">Nút nhỏ</x-storefront.button>
            <x-storefront.button disabled>Không khả dụng</x-storefront.button>
            <x-storefront.button href="#" variant="outline">Liên kết dạng nút</x-storefront.button>
        </div>
        <div style="max-width: 420px">
            <x-storefront.button block>Tiến hành thanh toán</x-storefront.button>
        </div>
    </section>

    <section class="kit-section">
        <h2>Nhãn</h2>
        <div class="kit-row">
            <span class="badge badge--sale">-43%</span>
            <span class="badge badge--success">Còn hàng</span>
            <span class="badge badge--muted">Hết hàng</span>
        </div>
    </section>

    <section class="kit-section">
        <h2>Thông báo</h2>
        <x-storefront.alert type="success" dismissible>Đã thêm sản phẩm vào giỏ hàng.</x-storefront.alert>
        <x-storefront.alert type="error">Sản phẩm không đủ số lượng tồn kho.</x-storefront.alert>
        <x-storefront.alert type="warning">Giá sản phẩm đã thay đổi kể từ lần xem trước.</x-storefront.alert>
        <x-storefront.alert type="info">Mua thêm @money(97000) để được miễn phí giao hàng.</x-storefront.alert>
    </section>

    <section class="kit-section">
        <h2>Biểu mẫu</h2>
        <form style="max-width: 590px" onsubmit="return false">
            <x-storefront.input name="demo_name" label="Họ và tên" required />
            <x-storefront.input name="demo_phone" label="Số điện thoại" type="tel" hint="Dùng để đăng nhập và liên hệ giao hàng." />
            <x-storefront.input name="demo_password" label="Mật khẩu" type="password" required />
            <x-storefront.select name="demo_method" label="Hình thức nhận hàng" :options="['DELIVERY' => 'Giao tận nơi', 'PICKUP' => 'Nhận tại cửa hàng']" placeholder="-- Chọn --" />
            <x-storefront.textarea name="demo_note" label="Ghi chú đơn hàng" rows="3" />
            <div class="kit-row">
                <x-storefront.checkbox name="demo_remember" label="Ghi nhớ đăng nhập" />
                <x-storefront.checkbox name="demo_unit" type="radio" value="CAN" label="Lon" checked />
                <x-storefront.checkbox name="demo_unit" type="radio" value="CARTON" label="Thùng 24 lon" />
            </div>
            <x-storefront.button type="submit" block>Đăng ký</x-storefront.button>
        </form>
    </section>

    <section class="kit-section">
        <h2>Bảng</h2>
        <x-storefront.table :headers="['Sản phẩm', 'Đơn vị', ['label' => 'Đơn giá', 'numeric' => true], ['label' => 'Số lượng', 'numeric' => true], ['label' => 'Thành tiền', 'numeric' => true]]">
            <tr><td>Bia Tiger 330 ml</td><td>Thùng 24 lon</td><td class="is-numeric">@money(560000)</td><td class="is-numeric">2</td><td class="is-numeric"><strong>@money(1120000)</strong></td></tr>
            <tr><td>Bia Tiger 330 ml</td><td>Lon</td><td class="is-numeric">@money(25000)</td><td class="is-numeric">5</td><td class="is-numeric"><strong>@money(125000)</strong></td></tr>
        </x-storefront.table>
        <x-storefront.table :headers="['Mã đơn', 'Ngày đặt', 'Trạng thái']" empty emptyText="Bạn chưa có đơn hàng nào." />
    </section>

    <section class="kit-section">
        <h2>Khung nội dung và hộp thoại</h2>
        <div class="kit-row" style="align-items: stretch">
            <div class="card" style="flex: 1; min-width: 260px">Khung viền (card)</div>
            <div class="panel" style="flex: 1; min-width: 260px">Khung nền nhạt (panel)</div>
        </div>
        <x-storefront.button variant="outline" data-modal-open="demo-modal">Mở hộp thoại</x-storefront.button>
    </section>

    @push('modals')
        <x-storefront.modal id="demo-modal" title="Đăng nhập">
            <x-storefront.input name="demo_login" label="Số điện thoại hoặc email" required />
            <x-storefront.input name="demo_login_password" label="Mật khẩu" type="password" required />
            <x-slot:footer>
                <x-storefront.button variant="secondary" data-modal-close>Đóng</x-storefront.button>
                <x-storefront.button>Đăng nhập</x-storefront.button>
            </x-slot:footer>
        </x-storefront.modal>
    @endpush
</x-layouts.storefront>
