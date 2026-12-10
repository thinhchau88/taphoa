<x-layouts.storefront title="Đổi mật khẩu" :breadcrumbs="[['label' => 'Tài khoản', 'url' => route('account.index')], ['label' => 'Đổi mật khẩu']]">
    <div style="max-width: 520px; margin: 0 auto;">
        <div class="panel">
            <h1 style="margin: 0 0 16px; font-size: 22px;">Đổi mật khẩu</h1>

            <form method="post" action="{{ route('account.password.update') }}">
                @csrf
                @method('PUT')

                <x-storefront.input name="current_password" type="password" label="Mật khẩu hiện tại" required />
                <x-storefront.input name="password" type="password" label="Mật khẩu mới" required hint="Ít nhất 8 ký tự, gồm cả chữ và số." />
                <x-storefront.input name="password_confirmation" type="password" label="Xác nhận mật khẩu mới" required />

                <div style="display: flex; gap: 12px;">
                    <x-storefront.button type="submit" variant="primary">Cập nhật mật khẩu</x-storefront.button>
                    <x-storefront.button :href="route('account.index')" variant="secondary">Quay lại</x-storefront.button>
                </div>
            </form>
        </div>
    </div>
</x-layouts.storefront>
