@php
    $isEdit = $target !== null;
    $title = $isEdit ? 'Cập nhật nhân viên: '.$target->name : 'Thêm nhân viên mới';
    $assignedRoleIds = $isEdit ? array_map(fn ($r) => $r->id, $target->roles) : [];
@endphp
<x-layouts.admin :title="$title" :breadcrumbs="[['label' => 'Nhân viên', 'url' => route('admin.admins.index')], ['label' => $isEdit ? 'Cập nhật' : 'Thêm mới']]">
    <x-admin.card>
        <form method="post" action="{{ $isEdit ? route('admin.admins.update', $target->id) : route('admin.admins.store') }}" enctype="multipart/form-data">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <div class="row">
                <div class="col-md-6">
                    <x-admin.input name="name" label="Họ và tên" :value="$target?->name" required />
                    <x-admin.input name="email" type="email" label="Email" :value="$target?->email" required />
                    <x-admin.input name="phone" label="Số điện thoại" :value="$target?->phone" />
                </div>
                <div class="col-md-6">
                    <x-admin.input name="password" type="password" label="{{ $isEdit ? 'Mật khẩu mới (để trống nếu không đổi)' : 'Mật khẩu' }}" :required="! $isEdit" hint="Ít nhất 8 ký tự, gồm cả chữ và số." />
                    <x-admin.input name="password_confirmation" type="password" label="Xác nhận mật khẩu" :required="! $isEdit" />
                    <x-admin.input name="avatar" type="file" label="Ảnh đại diện" accept="image/*" />
                </div>
            </div>

            @if (! $target?->isSuperAdmin)
                <div class="mb-3">
                    <label class="form-label">Vai trò</label>
                    <div class="row g-2">
                        @foreach ($roles as $role)
                            @if ($role->code !== 'SUPER_ADMIN')
                                <div class="col-md-4">
                                    <label class="form-check">
                                        <input class="form-check-input" type="checkbox" name="roles[]" value="{{ $role->id }}"
                                            @checked(in_array($role->id, old('roles', $assignedRoleIds)))>
                                        <span class="form-check-label">{{ $role->name }} <span class="text-secondary small">({{ $role->code }})</span></span>
                                    </label>
                                </div>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="d-flex gap-2">
                <x-admin.button type="submit" variant="primary">{{ $isEdit ? 'Lưu thay đổi' : 'Tạo tài khoản' }}</x-admin.button>
                <x-admin.button :href="route('admin.admins.index')" variant="secondary">Quay lại</x-admin.button>
            </div>
        </form>
    </x-admin.card>
</x-layouts.admin>
