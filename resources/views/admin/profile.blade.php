<x-layouts.admin title="Hồ sơ cá nhân" :breadcrumbs="[['label' => 'Hệ thống'], ['label' => 'Hồ sơ cá nhân']]">
    <div class="row row-cards">
        <div class="col-md-6">
            <x-admin.card title="Thông tin tài khoản">
                <form method="post" action="{{ route('admin.profile.update') }}" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')

                    <x-admin.input name="name" label="Họ và tên" :value="$admin->name" required />
                    <x-admin.input name="email" type="email" label="Email" :value="$admin->email" required />
                    <x-admin.input name="phone" label="Số điện thoại" :value="$admin->phone" />
                    <x-admin.input name="avatar" type="file" label="Ảnh đại diện" accept="image/*" />

                    <x-admin.button type="submit" variant="primary">Lưu thay đổi</x-admin.button>
                </form>
            </x-admin.card>
        </div>

        <div class="col-md-6">
            <x-admin.card title="Đổi mật khẩu">
                <form method="post" action="{{ route('admin.profile.password') }}">
                    @csrf
                    @method('PUT')

                    <x-admin.input name="current_password" type="password" label="Mật khẩu hiện tại" required />
                    <x-admin.input name="password" type="password" label="Mật khẩu mới" required hint="Ít nhất 8 ký tự, gồm cả chữ và số." />
                    <x-admin.input name="password_confirmation" type="password" label="Xác nhận mật khẩu mới" required />

                    <x-admin.button type="submit" variant="primary">Cập nhật mật khẩu</x-admin.button>
                </form>
            </x-admin.card>
        </div>
    </div>
</x-layouts.admin>
