@php
    $storeName = config('app.name');
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>Đăng nhập quản trị | {{ $storeName }}</title>
    @vite(['resources/css/admin/app.css', 'resources/js/admin/app.js'])
</head>
<body class="d-flex flex-column bg-body-tertiary">
    <div class="page page-center">
        <div class="container container-tight py-4">
            <div class="text-center mb-4">
                <a href="{{ route('admin.login') }}" class="navbar-brand navbar-brand-autodark text-decoration-none">
                    <span class="h2 mb-0"><i class="ti ti-shopping-bag me-1"></i> {{ $storeName }} — Quản trị</span>
                </a>
            </div>
            <div class="card card-md">
                <div class="card-body">
                    <h2 class="h2 text-center mb-4">Đăng nhập hệ thống</h2>

                    <x-admin.flash />

                    @if (session('status'))
                        <x-admin.alert type="success" :message="session('status')" />
                    @endif

                    <form method="post" action="{{ route('admin.login.store') }}">
                        @csrf

                        <x-admin.input
                            name="identifier"
                            label="Email hoặc Số điện thoại"
                            required
                            autofocus
                        />

                        <x-admin.input
                            name="password"
                            type="password"
                            label="Mật khẩu"
                            required
                        />

                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <x-admin.checkbox name="remember" label="Ghi nhớ đăng nhập" />
                            <a href="{{ route('admin.password.request') }}" class="small">Quên mật khẩu?</a>
                        </div>

                        <div class="form-footer">
                            <button type="submit" class="btn btn-primary w-100">Đăng nhập</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
