@props([
    'title' => 'Tài khoản của tôi',
    'breadcrumbs' => [],
    'active' => 'profile',
    'customer' => null,
])

@php
    $authCustomer = auth('customer')->user();
    $displayName = $customer->name ?? $authCustomer?->name ?? 'Khách hàng';
    $displayCode = $customer->code ?? $authCustomer?->code ?? null;
    $displayGroup = $customer->customerGroupName ?? null;
    if ($displayGroup === null && $authCustomer !== null && method_exists($authCustomer, 'customerGroup')) {
        $displayGroup = $authCustomer->customerGroup?->name;
    }

    $navItems = [
        ['key' => 'profile', 'label' => 'Thông tin & Địa chỉ', 'icon' => 'ti-user', 'route' => 'account.index'],
        ['key' => 'orders', 'label' => 'Đơn hàng của tôi', 'icon' => 'ti-receipt', 'route' => 'account.orders.index'],
        ['key' => 'wishlist', 'label' => 'Sản phẩm yêu thích', 'icon' => 'ti-heart', 'route' => 'wishlist.index'],
        ['key' => 'password', 'label' => 'Đổi mật khẩu', 'icon' => 'ti-lock', 'route' => 'account.password'],
    ];
@endphp

<x-layouts.storefront :title="$title" :breadcrumbs="$breadcrumbs">
    <div class="layout-split layout-split--aside">
        <aside class="panel account-sidebar" data-account-sidebar aria-label="Menu tài khoản cá nhân">
            <div class="account-sidebar__profile">
                <div class="account-sidebar__name">{{ $displayName }}</div>
                @if ($displayCode)
                    <div class="account-sidebar__code">Mã KH: {{ $displayCode }}</div>
                @endif
                @if ($displayGroup)
                    <div class="account-sidebar__group">
                        <span class="badge badge--primary">Nhóm: {{ $displayGroup }}</span>
                    </div>
                @endif
            </div>

            <nav aria-label="Điều hướng tài khoản">
                <ul class="account-sidebar__nav">
                    @foreach ($navItems as $item)
                        @if (Route::has($item['route']))
                            <li>
                                <a
                                    href="{{ route($item['route']) }}"
                                    class="account-sidebar__link {{ $active === $item['key'] ? 'is-active' : '' }}"
                                    @if ($active === $item['key']) aria-current="page" @endif
                                >
                                    <i class="ti {{ $item['icon'] }}" aria-hidden="true"></i>
                                    <span>{{ $item['label'] }}</span>
                                </a>
                            </li>
                        @endif
                    @endforeach
                    @if (Route::has('logout'))
                        <li>
                            <form method="post" action="{{ route('logout') }}" style="margin: 0;">
                                @csrf
                                <button type="submit" class="account-sidebar__link account-sidebar__logout-btn">
                                    <i class="ti ti-logout" aria-hidden="true"></i>
                                    <span>Đăng xuất</span>
                                </button>
                            </form>
                        </li>
                    @endif
                </ul>
            </nav>
        </aside>

        <div class="account-content" style="display: grid; gap: 20px; min-width: 0;">
            {{ $slot }}
        </div>
    </div>
</x-layouts.storefront>
