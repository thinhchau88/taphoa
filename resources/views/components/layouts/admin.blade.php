{{--
    Base layout of the back office (Tabler: vertical sidebar + top bar).
    Usage:
        <x-layouts.admin title="Đơn hàng" :breadcrumbs="[['label' => 'Bán hàng'], ['label' => 'Đơn hàng']]">
            <x-slot:actions> ...buttons... </x-slot:actions>
            ...page content...
        </x-layouts.admin>
    The menu comes from config/navigation.php; entries without a route yet are shown greyed out.
--}}
@props(['title' => null, 'pretitle' => null, 'breadcrumbs' => []])

@php
    $storeName = $store['name'] ?? config('app.name');
    // Read by resources/js/shared/format.js so client-side formatting matches the server.
    $shopConfig = [
        'locale' => 'vi-VN',
        'displayTimezone' => config('shop.display_timezone'),
        'currencySymbol' => config('shop.currency.symbol'),
    ];
@endphp
<!DOCTYPE html>
{{-- data-bs-navbar-position="combined" tells Tabler this page has a sidebar AND a top bar. --}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-navbar-position="combined">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ? $title.' | ' : '' }}Quản trị {{ $storeName }}</title>
    <meta name="shop-config" content="{{ json_encode($shopConfig) }}">
    @vite(['resources/css/admin/app.css', 'resources/js/admin/app.js'])
    @stack('head')
</head>
<body>
    <div class="page">
        <aside class="navbar navbar-vertical navbar-expand-lg" data-bs-theme="dark">
            <div class="container-fluid">
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#sidebar-menu" aria-controls="sidebar-menu" aria-expanded="false" aria-label="Mở menu">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="navbar-brand navbar-brand-autodark">
                    <a href="{{ Route::has('admin.dashboard') ? route('admin.dashboard') : '#' }}" class="text-decoration-none text-reset d-flex align-items-center">
                        <span class="brand-mark"><i class="ti ti-shopping-bag"></i></span>
                        <span>{{ $storeName }}</span>
                    </a>
                </div>
                <div class="collapse navbar-collapse" id="sidebar-menu">
                    <ul class="navbar-nav pt-lg-3">
                        @foreach (config('navigation.admin') as $group)
                            @php
                                $adminUser = auth('admin')->user();
                                $visibleItems = array_filter(
                                    $group['items'],
                                    fn (array $item): bool => empty($item['permission']) || $adminUser === null || $adminUser->can($item['permission']),
                                );
                            @endphp
                            @if ($visibleItems !== [])
                                <li class="nav-item mt-3 px-3 text-uppercase small text-secondary">{{ $group['label'] }}</li>
                                @foreach ($visibleItems as $item)
                                    @php $exists = Route::has($item['route']); @endphp
                                    <li class="nav-item {{ $exists && request()->routeIs($item['route'].'*') ? 'active' : '' }}">
                                        <a class="nav-link {{ $exists ? '' : 'is-pending' }}"
                                           href="{{ $exists ? route($item['route']) : '#' }}"
                                           @unless ($exists) aria-disabled="true" tabindex="-1" title="Chưa triển khai" @endunless>
                                            <span class="nav-link-icon d-md-none d-lg-inline-block"><i class="{{ $item['icon'] }}"></i></span>
                                            <span class="nav-link-title">{{ $item['label'] }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            @endif
                        @endforeach
                    </ul>
                </div>
            </div>
        </aside>

        <header class="navbar navbar-expand-md d-none d-lg-flex d-print-none">
            <div class="container-xl">
                <div class="navbar-nav flex-row order-md-last ms-auto align-items-center gap-3">
                    <a class="nav-link" href="{{ url('/') }}" target="_blank" rel="noopener">
                        <i class="ti ti-external-link me-1"></i> Xem website
                    </a>
                    @if (auth('admin')->check())
                        @php $currentAdmin = auth('admin')->user(); @endphp
                        <div class="nav-item dropdown">
                            <a href="#" class="nav-link d-flex lh-1 text-reset p-0" data-bs-toggle="dropdown" aria-label="Tài khoản quản trị">
                                <span class="avatar avatar-sm bg-teal-lt me-2">{{ mb_strtoupper(mb_substr($currentAdmin->name, 0, 1)) }}</span>
                                <div class="d-none d-xl-block ps-1">
                                    <div>{{ $currentAdmin->name }}</div>
                                    <div class="mt-1 small text-secondary">{{ $currentAdmin->isSuperAdmin() ? 'Super Admin' : 'Nhân viên' }}</div>
                                </div>
                            </a>
                            <div class="dropdown-menu dropdown-menu-end dropdown-menu-arrow">
                                <a href="{{ route('admin.profile') }}" class="dropdown-item">Hồ sơ cá nhân</a>
                                <div class="dropdown-divider"></div>
                                <form method="post" action="{{ route('admin.logout') }}">
                                    @csrf
                                    <button type="submit" class="dropdown-item text-danger">Đăng xuất</button>
                                </form>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </header>

        <div class="page-wrapper">
            <x-admin.page-header :title="$title" :pretitle="$pretitle" :breadcrumbs="$breadcrumbs">
                {{ $actions ?? '' }}
            </x-admin.page-header>

            <div class="page-body">
                <div class="container-xl">
                    <x-admin.flash />

                    {{ $slot }}
                </div>
            </div>

            <footer class="footer footer-transparent d-print-none">
                <div class="container-xl">
                    <span class="text-secondary">&copy; {{ now()->year }} {{ $storeName }}</span>
                </div>
            </footer>
        </div>
    </div>

    @stack('modals')
    @stack('scripts')
</body>
</html>
