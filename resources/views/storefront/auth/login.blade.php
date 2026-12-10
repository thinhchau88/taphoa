<x-layouts.storefront title="Đăng nhập" :breadcrumbs="[['label' => 'Đăng nhập']]">
    <div style="max-width: 480px; margin: 24px auto;">
        <div class="panel">
            <h1 style="margin: 0 0 8px; font-size: 24px;">Đăng nhập</h1>
            <p class="text-muted" style="margin: 0 0 20px;">Đăng nhập bằng số điện thoại hoặc email của bạn.</p>

            @if (session('status'))
                <x-storefront.alert type="success" :message="session('status')" />
            @endif

            <form method="post" action="{{ route('login.store') }}">
                @csrf

                <x-storefront.input
                    name="identifier"
                    label="Số điện thoại hoặc Email"
                    required
                    autofocus
                    placeholder="0901234567 hoặc email@example.com"
                />

                <x-storefront.input
                    name="password"
                    type="password"
                    label="Mật khẩu"
                    required
                />

                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
                    <x-storefront.checkbox name="remember" label="Ghi nhớ đăng nhập" />
                    <a href="{{ route('password.request') }}" style="font-size: 14px;">Quên mật khẩu?</a>
                </div>

                <x-storefront.button type="submit" variant="primary" :block="true">
                    Đăng nhập
                </x-storefront.button>
            </form>

            <p style="margin: 20px 0 0; text-align: center; font-size: 14px;">
                Chưa có tài khoản?
                <a href="{{ route('register') }}">Đăng ký ngay</a>
            </p>
        </div>
    </div>
</x-layouts.storefront>
