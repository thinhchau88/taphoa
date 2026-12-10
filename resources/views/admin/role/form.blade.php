@php
    $isEdit = $role !== null;
    $title = $isEdit ? 'Phân quyền: '.$role->name : 'Tạo vai trò mới';
    $selectedCodes = $isEdit ? $role->permissionCodes : [];
@endphp
<x-layouts.admin :title="$title" :breadcrumbs="[['label' => 'Vai trò & Quyền', 'url' => route('admin.roles.index')], ['label' => $isEdit ? 'Chỉnh sửa' : 'Tạo mới']]">
    <x-admin.card>
        <form method="post" action="{{ $isEdit ? route('admin.roles.update', $role->id) : route('admin.roles.store') }}">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <div class="row">
                @if (! $isEdit)
                    <div class="col-md-4">
                        <x-admin.input name="code" label="Mã vai trò" required placeholder="SALE_STAFF" />
                    </div>
                @endif
                <div class="col-md-4">
                    <x-admin.input name="name" label="Tên vai trò" :value="$role?->name" required />
                </div>
                <div class="col-md-4">
                    <x-admin.input name="description" label="Mô tả" :value="$role?->description" />
                </div>
            </div>

            <div class="mb-4">
                <label class="form-label">Danh sách quyền</label>
                <div class="row g-3">
                    @foreach ($permissionsByModule as $module => $permissions)
                        <div class="col-md-4">
                            <div class="border rounded p-3 h-100">
                                <div class="fw-bold text-uppercase small text-secondary mb-2">{{ $module }}</div>
                                @foreach ($permissions as $permission)
                                    <label class="form-check">
                                        <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $permission->id }}"
                                            @checked(in_array($permission->code, $selectedCodes, true))>
                                        <span class="form-check-label">{{ $permission->name }} <code class="small">{{ $permission->code }}</code></span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="d-flex gap-2">
                <x-admin.button type="submit" variant="primary">{{ $isEdit ? 'Lưu phân quyền' : 'Tạo vai trò' }}</x-admin.button>
                <x-admin.button :href="route('admin.roles.index')" variant="secondary">Quay lại</x-admin.button>
            </div>
        </form>
    </x-admin.card>
</x-layouts.admin>
