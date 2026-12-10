<x-layouts.storefront title="Đăng ký" :breadcrumbs="[['label' => 'Đăng ký']]">
    <div style="max-width: 520px; margin: 24px auto;">
        <div class="panel">
            <h1 style="margin: 0 0 8px; font-size: 24px;">Đăng ký tài khoản</h1>
            <p class="text-muted" style="margin: 0 0 20px;">Tạo tài khoản khách hàng để mua sắm và theo dõi đơn hàng.</p>

            <form method="post" action="{{ route('register.store') }}">
                @csrf

                <x-storefront.input
                    name="name"
                    label="Họ và tên"
                    required
                    autofocus
                />

                <x-storefront.input
                    name="phone"
                    label="Số điện thoại"
                    required
                    placeholder="0901234567"
                />

                <x-storefront.input
                    name="email"
                    type="email"
                    label="Email"
                    hint="Dùng để khôi phục mật khẩu khi cần (tùy chọn)."
                />

                <x-storefront.input
                    name="password"
                    type="password"
                    label="Mật khẩu"
                    required
                    hint="Ít nhất 8 ký tự, gồm cả chữ và số."
                />

                <x-storefront.input
                    name="password_confirmation"
                    type="password"
                    label="Xác nhận mật khẩu"
                    required
                />

                <x-storefront.button type="submit" variant="primary" :block="true">
                    Đăng ký
                </x-storefront.button>
            </form>

            <p style="margin: 20px 0 0; text-align: center; font-size: 14px;">
                Đã có tài khoản?
                <a href="{{ route('login') }}">Đăng nhập</a>
            </p>
        </div>
    </div>
</x-layouts.storefront>
