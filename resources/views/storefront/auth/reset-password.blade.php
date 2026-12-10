<x-layouts.storefront title="Đặt lại mật khẩu" :breadcrumbs="[['label' => 'Đặt lại mật khẩu']]">
    <div style="max-width: 480px; margin: 24px auto;">
        <div class="panel">
            <h1 style="margin: 0 0 8px; font-size: 24px;">Đặt lại mật khẩu</h1>

            <form method="post" action="{{ route('password.update') }}">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">

                <x-storefront.input
                    name="email"
                    type="email"
                    label="Email"
                    :value="$email"
                    required
                />

                <x-storefront.input
                    name="password"
                    type="password"
                    label="Mật khẩu mới"
                    required
                    hint="Ít nhất 8 ký tự, gồm cả chữ và số."
                />

                <x-storefront.input
                    name="password_confirmation"
                    type="password"
                    label="Xác nhận mật khẩu mới"
                    required
                />

                <x-storefront.button type="submit" variant="primary" :block="true">
                    Cập nhật mật khẩu
                </x-storefront.button>
            </form>
        </div>
    </div>
</x-layouts.storefront>
