@php($isEdit = $banner !== null)
<x-layouts.admin :title="$isEdit ? 'Sửa banner' : 'Thêm banner'" :breadcrumbs="[['label' => 'Banner', 'url' => route('admin.banners.index')], ['label' => $isEdit ? 'Cập nhật' : 'Thêm mới']]">
    <x-admin.card>
        <form method="post" action="{{ $isEdit ? route('admin.banners.update', $banner->id) : route('admin.banners.store') }}" enctype="multipart/form-data">
            @csrf
            @if ($isEdit) @method('PUT') @endif
            <x-admin.select name="position" label="Vị trí hiển thị" :options="collect($positions)->mapWithKeys(fn ($p) => [$p->value => $p->label()])->all()" :value="$banner?->position" required />
            @include('admin.slider._fields', ['item' => $banner])
            <div class="d-flex gap-2 mt-3">
                <x-admin.button type="submit" variant="primary">{{ $isEdit ? 'Lưu thay đổi' : 'Tạo banner' }}</x-admin.button>
                <x-admin.button :href="route('admin.banners.index')" variant="secondary">Quay lại</x-admin.button>
            </div>
        </form>
    </x-admin.card>
</x-layouts.admin>
