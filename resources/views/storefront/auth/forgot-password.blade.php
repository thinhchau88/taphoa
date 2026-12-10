<x-layouts.storefront title="Quên mật khẩu" :breadcrumbs="[['label' => 'Đăng nhập', 'url' => route('login')], ['label' => 'Quên mật khẩu']]">
    <div style="max-width: 480px; margin: 24px auto;">
        <div class="panel">
            <h1 style="margin: 0 0 8px; font-size: 24px;">Quên mật khẩu</h1>
            <p class="text-muted" style="margin: 0 0 20px;">Nhập email đã đăng ký để nhận liên kết đặt lại mật khẩu.</p>

            @if (session('status'))
                <x-storefront.alert type="success" :message="session('status')" />
            @endif

            <form method="post" action="{{ route('password.email') }}">
                @csrf

                <x-storefront.input
                    name="email"
                    type="email"
                    label="Email"
                    required
                    autofocus
                />

                <x-storefront.button type="submit" variant="primary" :block="true">
                    Gửi liên kết đặt lại mật khẩu
                </x-storefront.button>
            </form>
        </div>
    </div>
</x-layouts.storefront>
