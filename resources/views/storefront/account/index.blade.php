<x-layouts.storefront title="Tài khoản của tôi" :breadcrumbs="[['label' => 'Tài khoản']]">
    <div style="display: grid; grid-template-columns: 260px 1fr; gap: 24px; align-items: start;">
        <aside class="panel">
            <div style="margin-bottom: 16px;">
                <div style="font-weight: 700; font-size: 16px;">{{ $customer->name }}</div>
                <div class="text-muted" style="font-size: 13px;">Mã KH: {{ $customer->code }}</div>
                <div style="margin-top: 8px; display: inline-block; padding: 3px 10px; border-radius: 999px; background: var(--color-surface-tint, #f2f6f6); font-size: 12px; font-weight: 600;">
                    Nhóm: {{ $customer->customerGroupName }}
                </div>
            </div>
            <ul style="list-style: none; padding: 0; margin: 0; display: grid; gap: 8px;">
                <li><a href="{{ route('account.index') }}" style="font-weight: 600;">Thông tin &amp; Địa chỉ</a></li>
                <li><a href="{{ route('account.orders.index') }}">Đơn hàng của tôi</a></li>
                <li><a href="{{ route('account.password') }}">Đổi mật khẩu</a></li>
                <li>
                    <form method="post" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" style="background: none; border: 0; padding: 0; color: inherit; cursor: pointer;">Đăng xuất</button>
                    </form>
                </li>
            </ul>
        </aside>

        <div style="display: grid; gap: 20px;">
            <section class="panel">
                <h1 style="margin: 0 0 16px; font-size: 22px;">Thông tin cá nhân</h1>
                <form method="post" action="{{ route('account.update') }}">
                    @csrf
                    @method('PUT')
                    <x-storefront.input name="name" label="Họ và tên" :value="$customer->name" required />
                    <x-storefront.input name="phone" label="Số điện thoại" :value="$customer->phone" required />
                    <x-storefront.input name="email" type="email" label="Email" :value="$customer->email" />
                    <x-storefront.button type="submit" variant="primary">Lưu thay đổi</x-storefront.button>
                </form>
            </section>

            <section class="panel">
                <h2 style="margin: 0 0 12px; font-size: 18px;">Sổ địa chỉ giao hàng</h2>
                @if (count($addresses) > 0)
                    <div style="display: grid; gap: 10px; margin-bottom: 16px;">
                        @foreach ($addresses as $addr)
                            <div style="border: 1px solid var(--color-border); border-radius: var(--radius-sm); padding: 10px; display: flex; justify-content: space-between; align-items: center; gap: 10px;">
                                <div>
                                    <div style="font-weight: 600;">
                                        {{ $addr->recipientName }} · {{ $addr->phone }}
                                        @if ($addr->isDefault)
                                            <span style="font-size: 12px; color: var(--color-primary);">(Mặc định)</span>
                                        @endif
                                    </div>
                                    <div class="text-muted" style="font-size: 13px;">{{ $addr->fullAddress() }}</div>
                                </div>
                                <div style="display: flex; gap: 6px;">
                                    @if (!$addr->isDefault)
                                        <form method="POST" action="{{ route('account.addresses.default', $addr->id) }}">
                                            @csrf
                                            <button type="submit" class="btn btn--outline" style="padding: 4px 8px; font-size: 12px;">Đặt mặc định</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('account.addresses.destroy', $addr->id) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn--outline" style="padding: 4px 8px; font-size: 12px; color: var(--color-danger);">Xóa</button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                <form method="POST" action="{{ route('account.addresses.store') }}">
                    @csrf
                    <h3 style="font-size: 15px; margin-bottom: 10px;">Thêm địa chỉ mới</h3>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                        <x-storefront.input name="recipient_name" label="Người nhận" required />
                        <x-storefront.input name="phone" label="Số điện thoại" required />
                    </div>
                    <x-storefront.input name="address_line" label="Số nhà, đường" required />
                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px;">
                        <x-storefront.input name="ward" label="Phường/Xã" />
                        <x-storefront.input name="district" label="Quận/Huyện" />
                        <x-storefront.input name="province" label="Tỉnh/TP" />
                    </div>
                    <x-storefront.button type="submit" variant="primary">Thêm địa chỉ</x-storefront.button>
                </form>
            </section>
        </div>
    </div>
</x-layouts.storefront>
