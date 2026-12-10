@php($isEdit = $slider !== null)
<x-layouts.admin :title="$isEdit ? 'Sửa slider' : 'Thêm slider'" :breadcrumbs="[['label' => 'Slider', 'url' => route('admin.sliders.index')], ['label' => $isEdit ? 'Cập nhật' : 'Thêm mới']]">
    <x-admin.card>
        <form method="post" action="{{ $isEdit ? route('admin.sliders.update', $slider->id) : route('admin.sliders.store') }}" enctype="multipart/form-data">
            @csrf
            @if ($isEdit) @method('PUT') @endif
            @include('admin.slider._fields', ['item' => $slider])
            <div class="d-flex gap-2 mt-3">
                <x-admin.button type="submit" variant="primary">{{ $isEdit ? 'Lưu thay đổi' : 'Tạo slider' }}</x-admin.button>
                <x-admin.button :href="route('admin.sliders.index')" variant="secondary">Quay lại</x-admin.button>
            </div>
        </form>
    </x-admin.card>
</x-layouts.admin>
