{{--
    Base layout of the customer website (header, navigation, footer).
    Usage:
        <x-layouts.storefront title="Giỏ hàng" :breadcrumbs="[['label' => 'Giỏ hàng']]">
            ...page content...
        </x-layouts.storefront>
    $store is provided by the Setting module (store name, phone, announcement...).
--}}
@props(['title' => null, 'breadcrumbs' => [], 'description' => null, 'canonical' => null])

@php
    $storeName = $store['name'] ?? config('app.name');
    $nav = config('navigation.storefront');
    // Read by resources/js/shared/format.js so client-side formatting matches the server.
    $shopConfig = [
        'locale' => 'vi-VN',
        'displayTimezone' => config('shop.display_timezone'),
        'currencySymbol' => config('shop.currency.symbol'),
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' | '.$storeName : $storeName }}</title>
    @if ($description)
        <meta name="description" content="{{ $description }}">
    @endif
    @if ($canonical)
        <link rel="canonical" href="{{ $canonical }}">
    @endif
    <meta name="shop-config" content="{{ json_encode($shopConfig) }}">
    @vite(['resources/css/storefront/app.css', 'resources/js/storefront/app.js'])
    @stack('head')
</head>
<body>
    <a class="visually-hidden" href="#main">Bỏ qua và tới nội dung chính</a>

    @if (! empty($store['announcement']))
        <div class="announcement" role="note">{{ $store['announcement'] }}</div>
    @endif

    <div class="topbar">
        <div class="container topbar__inner">
            <ul class="topbar__links">
                @foreach ($nav['utility'] as $item)
                    <li>
                        @if (Route::has($item['route']))
                            <a href="{{ route($item['route']) }}">{{ $item['label'] }}</a>
                        @else
                            <span class="is-disabled">{{ $item['label'] }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if (! empty($store['phone']))
                <span class="topbar__promise"><i class="ti ti-phone" aria-hidden="true"></i> {{ $store['phone'] }}</span>
            @endif
        </div>
    </div>

    <header class="header">
        <div class="container header__inner">
            <a class="logo" href="{{ url('/') }}" aria-label="{{ $storeName }} - Trang chủ">
                <span class="logo__mark" aria-hidden="true"><i class="ti ti-shopping-bag"></i></span>
                <span>{{ $storeName }}</span>
            </a>

            <form class="search" role="search" action="{{ Route::has('products.index') ? route('products.index') : '#' }}" method="get">
                <label class="visually-hidden" for="header-search">Tìm kiếm sản phẩm</label>
                <i class="ti ti-search search__icon" aria-hidden="true"></i>
                <input class="search__input" id="header-search" type="search" name="q" value="{{ request('q') }}" placeholder="Tìm sản phẩm, thương hiệu..." autocomplete="off">
            </form>

            <div class="header__actions">
                @php
                    $customerLoggedIn = auth('customer')->check();
                    $accountHref = $customerLoggedIn
                        ? (Route::has('account.index') ? route('account.index') : '#')
                        : (Route::has('login') ? route('login') : '#');
                @endphp
                <a class="icon-btn icon-btn--accent {{ $accountHref === '#' ? 'is-disabled' : '' }}" href="{{ $accountHref }}" aria-label="{{ $customerLoggedIn ? 'Tài khoản của tôi' : 'Đăng nhập' }}">
                    <i class="ti ti-user" aria-hidden="true"></i>
                </a>
                <a class="icon-btn {{ Route::has('cart.index') ? '' : 'is-disabled' }}" href="{{ Route::has('cart.index') ? route('cart.index') : '#' }}" aria-label="Giỏ hàng">
                    <i class="ti ti-shopping-cart" aria-hidden="true"></i>
                    <span class="icon-btn__count" data-cart-count>{{ $headerCartCount ?? 0 }}</span>
                </a>
                <div class="cart-summary" aria-hidden="true">
                    <div class="cart-summary__total" data-cart-total>{{ $headerCartCount ?? 0 }} sản phẩm</div>
                    <div class="cart-summary__label">Giỏ hàng</div>
                </div>
                <button class="icon-btn nav-toggle" type="button" data-nav-toggle aria-expanded="false" aria-controls="primary-nav" aria-label="Mở menu">
                    <i class="ti ti-menu-2" aria-hidden="true"></i>
                </button>
            </div>
        </div>
    </header>

    <nav class="nav" id="primary-nav" aria-label="Menu chính">
        <div class="container nav__inner">
            <ul class="nav__list">
                @foreach ($nav['primary'] as $item)
                    <li>
                        @if (Route::has($item['route']))
                            <a class="nav__link {{ request()->routeIs($item['route']) ? 'is-active' : '' }}" href="{{ route($item['route']) }}">{{ $item['label'] }}</a>
                        @else
                            <span class="nav__link is-disabled">{{ $item['label'] }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
            {{ $navExtra ?? '' }}
        </div>
    </nav>

    <main class="page" id="main">
        <div class="container">
            @if ($breadcrumbs)
                <x-storefront.breadcrumb :items="$breadcrumbs" />
            @endif

            <x-storefront.flash />

            {{ $slot }}
        </div>
    </main>

    <footer class="footer">
        <div class="container">
            <div class="footer__grid">
                <div>
                    <a class="logo" href="{{ url('/') }}">
                        <span class="logo__mark" aria-hidden="true"><i class="ti ti-shopping-bag"></i></span>
                        <span>{{ $storeName }}</span>
                    </a>
                    <div class="footer__contact">
                        @if (! empty($store['address']))
                            <p>{{ $store['address'] }}</p>
                        @endif
                        @if (! empty($store['phone']))
                            <p class="footer__phone">{{ $store['phone'] }}</p>
                        @endif
                        @if (! empty($store['email']))
                            <p><a href="mailto:{{ $store['email'] }}">{{ $store['email'] }}</a></p>
                        @endif
                    </div>
                </div>
                @foreach ($nav['footer'] as $column)
                    <div>
                        <h2 class="footer__title">{{ $column['label'] }}</h2>
                        <ul class="footer__links">
                            @foreach ($column['items'] as $item)
                                <li>
                                    @if (Route::has($item['route']))
                                        <a href="{{ route($item['route']) }}">{{ $item['label'] }}</a>
                                    @else
                                        <span class="is-disabled">{{ $item['label'] }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
            <div class="footer__bottom">
                <span>&copy; {{ now()->year }} {{ $storeName }}.</span>
                <span>Thanh toán: tiền mặt, chuyển khoản, MoMo, ZaloPay</span>
            </div>
        </div>
    </footer>

    @stack('modals')
    @stack('scripts')
</body>
</html>
