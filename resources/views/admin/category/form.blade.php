@php
    $isEdit = $category !== null;
    $title = $isEdit ? 'Sửa danh mục: '.$category->name : 'Thêm danh mục';
    $mediaDisk = config('filesystems.media_disk', 'public');
    $thumbUrl = $category?->imagePath ? Storage::disk($mediaDisk)->url($category->imagePath) : null;
    $bannerUrl = $category?->bannerPath ? Storage::disk($mediaDisk)->url($category->bannerPath) : null;
@endphp
<x-layouts.admin :title="$title" :breadcrumbs="[['label' => 'Danh mục', 'url' => route('admin.categories.index')], ['label' => $isEdit ? 'Cập nhật' : 'Thêm mới']]">
    <x-admin.card>
        <form method="post" action="{{ $isEdit ? route('admin.categories.update', $category->id) : route('admin.categories.store') }}" enctype="multipart/form-data">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <div class="row">
                <div class="col-md-6">
                    <div class="mb-3">
                        <label class="form-label" for="parent_id">Danh mục cha</label>
                        <select name="parent_id" id="parent_id" class="form-select">
                            <option value="">— Danh mục gốc —</option>
                            @foreach ($parents as $parent)
                                @if (! $isEdit || $parent->id !== $category->id)
                                    <option value="{{ $parent->id }}" @selected((int) old('parent_id', $category?->parentId) === $parent->id)>
                                        {{ str_repeat('— ', $parent->depth) }}{{ $parent->name }}
                                    </option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <x-admin.input name="name" label="Tên danh mục" :value="$category?->name" required />
                    <x-admin.input name="slug" label="Slug (để trống tự tạo)" :value="$category?->slug" />
                    <x-admin.textarea name="description" label="Mô tả danh mục" :value="$category?->description" rows="4" hint="Hiển thị trên đầu trang danh mục phía khách hàng." />
                </div>
                <div class="col-md-6">
                    <x-admin.input name="sort_order" type="number" label="Thứ tự hiển thị" :value="$category?->sortOrder ?? 0" />
                    <x-admin.input name="featured_sort_order" type="number" label="Thứ tự nổi bật" :value="$category?->featuredSortOrder ?? 0" />
                    <div class="mb-3">
                        <x-admin.checkbox name="is_active" label="Hiển thị (hoạt động)" :checked="old('is_active', $category?->isActive ?? true)" />
                        <x-admin.checkbox name="is_featured" label="Nổi bật trên trang chủ" :checked="old('is_featured', $category?->isFeatured ?? false)" />
                    </div>
                    <x-admin.input name="meta_title" label="SEO Meta Title" :value="$category?->metaTitle" />
                    <x-admin.textarea name="meta_description" label="SEO Meta Description" :value="$category?->metaDescription" />
                </div>
            </div>

            <hr class="my-3">
            <div class="row g-3 mb-3">
                <div class="col-md-5">
                    <div class="border rounded p-3 h-100">
                        <label class="form-label fw-semibold" for="category-image-input">Ảnh đại diện (Thumbnail)</label>
                        <div class="form-hint mb-2">Hiển thị ở mục Danh mục nổi bật trên trang chủ. Khuyến nghị tỉ lệ vuông (400×400px), JPG/PNG/WebP tối đa 4MB.</div>
                        <div class="d-flex align-items-center gap-3 mb-2">
                            <div class="border rounded bg-light d-flex align-items-center justify-content-center overflow-hidden flex-shrink-0" style="width: 88px; height: 88px;">
                                <img
                                    id="category-thumb-preview"
                                    src="{{ $thumbUrl ?? '' }}"
                                    alt="Preview thumbnail"
                                    class="{{ $thumbUrl ? '' : 'd-none' }}"
                                    style="width: 100%; height: 100%; object-fit: cover;"
                                >
                                <i id="category-thumb-placeholder" class="ti ti-photo text-secondary fs-2 {{ $thumbUrl ? 'd-none' : '' }}"></i>
                            </div>
                            <div class="flex-grow-1">
                                <input
                                    id="category-image-input"
                                    type="file"
                                    name="image"
                                    accept="image/jpeg,image/png,image/webp"
                                    class="form-control @error('image') is-invalid @enderror"
                                    data-preview-target="#category-thumb-preview"
                                    data-placeholder-target="#category-thumb-placeholder"
                                >
                                @error('image')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                @if ($thumbUrl)
                                    <label class="form-check mt-2 mb-0">
                                        <input type="checkbox" class="form-check-input" name="remove_image" value="1" @checked(old('remove_image'))>
                                        <span class="form-check-label text-danger small">Xóa ảnh đại diện hiện tại</span>
                                    </label>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-md-7">
                    <div class="border rounded p-3 h-100">
                        <label class="form-label fw-semibold" for="category-banner-input">Ảnh Banner danh mục</label>
                        <div class="form-hint mb-2">Hiển thị đầu trang danh mục (<code>/danh-muc/slug</code>). Khuyến nghị tỉ lệ rộng 16:4 (1440×360px), JPG/PNG/WebP tối đa 4MB.</div>
                        <div class="border rounded bg-light d-flex align-items-center justify-content-center overflow-hidden mb-2" style="width: 100%; height: 112px;">
                            <img
                                id="category-banner-preview"
                                src="{{ $bannerUrl ?? '' }}"
                                alt="Preview banner"
                                class="{{ $bannerUrl ? '' : 'd-none' }}"
                                style="width: 100%; height: 100%; object-fit: cover;"
                            >
                            <span id="category-banner-placeholder" class="text-secondary small {{ $bannerUrl ? 'd-none' : '' }}">
                                <i class="ti ti-panorama-horizontal me-1"></i>Chưa có ảnh banner
                            </span>
                        </div>
                        <input
                            id="category-banner-input"
                            type="file"
                            name="banner"
                            accept="image/jpeg,image/png,image/webp"
                            class="form-control @error('banner') is-invalid @enderror"
                            data-preview-target="#category-banner-preview"
                            data-placeholder-target="#category-banner-placeholder"
                        >
                        @error('banner')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        @if ($bannerUrl)
                            <label class="form-check mt-2 mb-0">
                                <input type="checkbox" class="form-check-input" name="remove_banner" value="1" @checked(old('remove_banner'))>
                                <span class="form-check-label text-danger small">Xóa ảnh banner hiện tại</span>
                            </label>
                        @endif
                    </div>
                </div>
            </div>

            <hr class="my-3">
            <div class="mb-3">
                <input type="hidden" name="sync_attributes" value="1">
                <label class="form-label fw-semibold">Thuộc tính áp dụng cho danh mục (Sinh biến thể &amp; Bộ lọc)</label>
                <div class="form-hint mb-2">
                    Chọn đúng các thuộc tính thuộc ngành hàng này (ví dụ: <strong>Bột giặt</strong> chỉ chọn <em>Khối lượng</em>; <strong>Nước giải khát</strong> chọn <em>Hương vị</em>, <em>Dung tích</em>). Nếu để trống, danh mục con sẽ tự kế thừa từ danh mục cha; nếu cả cây danh mục đều để trống thì hiển thị toàn bộ thuộc tính.
                </div>
                @if ($inheritedAttributes !== [])
                    <div class="alert alert-info py-2 small mb-2">
                        Đang kế thừa từ danh mục cha:
                        <strong>{{ implode(', ', array_map(static fn ($a): string => $a->name, $inheritedAttributes)) }}</strong>.
                        Tick chọn bên dưới nếu muốn ghi đè riêng cho danh mục này.
                    </div>
                @endif
                @php
                    $checkedAttrIds = array_map('intval', (array) old('attribute_ids', $selectedAttributeIds));
                @endphp
                <div class="row g-2">
                    @foreach ($allAttributes as $attr)
                        <div class="col-sm-6 col-md-4 col-lg-3">
                            <label class="form-check border rounded p-2 m-0 h-100">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    name="attribute_ids[]"
                                    value="{{ $attr->id }}"
                                    @checked(in_array($attr->id, $checkedAttrIds, true))
                                >
                                <span class="form-check-label">
                                    <span class="fw-semibold">{{ $attr->name }}</span>
                                    <span class="d-block small text-secondary">
                                        @if ($attr->isVariantDefining)
                                            <span class="badge bg-teal-lt">Biến thể</span>
                                        @endif
                                        @if ($attr->isFilterable)
                                            <span class="badge bg-azure-lt">Bộ lọc</span>
                                        @endif
                                    </span>
                                </span>
                            </label>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="d-flex gap-2">
                <x-admin.button type="submit" variant="primary">{{ $isEdit ? 'Lưu thay đổi' : 'Tạo danh mục' }}</x-admin.button>
                <x-admin.button :href="route('admin.categories.index')" variant="secondary">Quay lại</x-admin.button>
            </div>
        </form>
    </x-admin.card>

    @push('scripts')
        <script>
            document.querySelectorAll('input[data-preview-target]').forEach(function (input) {
                input.addEventListener('change', function () {
                    const preview = document.querySelector(input.dataset.previewTarget);
                    const placeholder = document.querySelector(input.dataset.placeholderTarget);
                    const file = input.files && input.files[0];
                    if (!file || !preview) {
                        return;
                    }
                    const reader = new FileReader();
                    reader.onload = function (e) {
                        preview.src = e.target.result;
                        preview.classList.remove('d-none');
                        if (placeholder) {
                            placeholder.classList.add('d-none');
                        }
                    };
                    reader.readAsDataURL(file);
                });
            });
        </script>
    @endpush
</x-layouts.admin>
