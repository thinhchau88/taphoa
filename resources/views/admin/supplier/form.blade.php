@php
    $isEdit = $supplier !== null;
    $title = $isEdit ? 'Sửa NCC: '.$supplier->name : 'Thêm nhà cung cấp';
@endphp
<x-layouts.admin :title="$title" :breadcrumbs="[['label' => 'Nhà cung cấp', 'url' => route('admin.suppliers.index')], ['label' => $isEdit ? 'Cập nhật' : 'Thêm mới']]">
    <x-admin.card>
        <form method="post" action="{{ $isEdit ? route('admin.suppliers.update', $supplier->id) : route('admin.suppliers.store') }}">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <div class="row">
                <div class="col-md-6">
                    @if (! $isEdit)
                        <x-admin.input name="code" label="Mã nhà cung cấp (để trống tự tạo)" placeholder="NCC001" />
                    @endif
                    <x-admin.input name="name" label="Tên nhà cung cấp" :value="$supplier?->name" required />
                    <x-admin.input name="contact_name" label="Người liên hệ" :value="$supplier?->contactName" />
                    <x-admin.input name="phone" label="Số điện thoại" :value="$supplier?->phone" />
                    <x-admin.input name="email" type="email" label="Email" :value="$supplier?->email" />
                </div>
                <div class="col-md-6">
                    <x-admin.input name="tax_code" label="Mã số thuế" :value="$supplier?->taxCode" />
                    <x-admin.input name="address" label="Địa chỉ" :value="$supplier?->address" />
                    <x-admin.textarea name="note" label="Ghi chú" :value="$supplier?->note" />
                    <x-admin.checkbox name="is_active" label="Đang hợp tác" :checked="old('is_active', $supplier?->isActive ?? true)" />
                </div>
            </div>

            <div class="d-flex gap-2 mt-3">
                <x-admin.button type="submit" variant="primary">{{ $isEdit ? 'Lưu thay đổi' : 'Thêm nhà cung cấp' }}</x-admin.button>
                <x-admin.button :href="route('admin.suppliers.index')" variant="secondary">Quay lại</x-admin.button>
            </div>
        </form>
    </x-admin.card>
</x-layouts.admin>
