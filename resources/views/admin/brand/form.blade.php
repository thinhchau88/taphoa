@php
    $isEdit = $brand !== null;
    $title = $isEdit ? 'Sửa thương hiệu: '.$brand->name : 'Thêm thương hiệu';
@endphp
<x-layouts.admin :title="$title" :breadcrumbs="[['label' => 'Thương hiệu', 'url' => route('admin.brands.index')], ['label' => $isEdit ? 'Cập nhật' : 'Thêm mới']]">
    <x-admin.card>
        <form method="post" action="{{ $isEdit ? route('admin.brands.update', $brand->id) : route('admin.brands.store') }}" enctype="multipart/form-data">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <div class="row">
                <div class="col-md-6">
                    <x-admin.input name="name" label="Tên thương hiệu" :value="$brand?->name" required />
                    <x-admin.input name="slug" label="Slug (để trống tự tạo)" :value="$brand?->slug" />
                    <x-admin.input name="sort_order" type="number" label="Thứ tự" :value="$brand?->sortOrder ?? 0" />
                    <x-admin.checkbox name="is_active" label="Hoạt động" :checked="old('is_active', $brand?->isActive ?? true)" />
                </div>
                <div class="col-md-6">
                    <x-admin.textarea name="description" label="Mô tả" :value="$brand?->description" />
                    <x-admin.input name="logo" type="file" label="Logo" accept="image/*" />
                </div>
            </div>

            <div class="d-flex gap-2 mt-3">
                <x-admin.button type="submit" variant="primary">{{ $isEdit ? 'Lưu thay đổi' : 'Tạo thương hiệu' }}</x-admin.button>
                <x-admin.button :href="route('admin.brands.index')" variant="secondary">Quay lại</x-admin.button>
            </div>
        </form>
    </x-admin.card>
</x-layouts.admin>
