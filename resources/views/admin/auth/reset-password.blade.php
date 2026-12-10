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
    <title>Đặt lại mật khẩu quản trị | {{ $storeName }}</title>
    @vite(['resources/css/admin/app.css', 'resources/js/admin/app.js'])
</head>
<body class="d-flex flex-column bg-body-tertiary">
    <div class="page page-center">
        <div class="container container-tight py-4">
            <div class="card card-md">
                <div class="card-body">
                    <h2 class="h2 text-center mb-4">Đặt lại mật khẩu quản trị</h2>

                    <form method="post" action="{{ route('admin.password.update') }}">
                        @csrf
                        <input type="hidden" name="token" value="{{ $token }}">
                        <x-admin.input name="email" type="email" label="Email" :value="$email" required />
                        <x-admin.input name="password" type="password" label="Mật khẩu mới" required hint="Ít nhất 8 ký tự, gồm cả chữ và số." />
                        <x-admin.input name="password_confirmation" type="password" label="Xác nhận mật khẩu mới" required />

                        <div class="form-footer">
                            <button type="submit" class="btn btn-primary w-100">Cập nhật mật khẩu</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
