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
    <title>Quên mật khẩu quản trị | {{ $storeName }}</title>
    @vite(['resources/css/admin/app.css', 'resources/js/admin/app.js'])
</head>
<body class="d-flex flex-column bg-body-tertiary">
    <div class="page page-center">
        <div class="container container-tight py-4">
            <div class="card card-md">
                <div class="card-body">
                    <h2 class="h2 text-center mb-2">Quên mật khẩu quản trị</h2>
                    <p class="text-secondary text-center mb-4">Nhập email tài khoản quản trị để nhận liên kết đặt lại mật khẩu.</p>

                    @if (session('status'))
                        <x-admin.alert type="success" :message="session('status')" />
                    @endif

                    <form method="post" action="{{ route('admin.password.email') }}">
                        @csrf
                        <x-admin.input name="email" type="email" label="Email" required autofocus />
                        <div class="form-footer">
                            <button type="submit" class="btn btn-primary w-100">Gửi liên kết đặt lại</button>
                        </div>
                    </form>
                </div>
            </div>
            <div class="text-center text-secondary mt-3">
                <a href="{{ route('admin.login') }}">Quay lại đăng nhập</a>
            </div>
        </div>
    </div>
</body>
</html>
