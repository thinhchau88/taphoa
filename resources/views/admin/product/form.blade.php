@php
    $isEdit = $product !== null;
    $title = $isEdit ? 'Sản phẩm: '.$product->name : 'Thêm sản phẩm mới';
    $mediaDisk = Storage::disk(config('filesystems.media_disk', 'public'));
@endphp
<x-layouts.admin :title="$title" :breadcrumbs="[['label' => 'Sản phẩm', 'url' => route('admin.products.index')], ['label' => $isEdit ? 'Cập nhật' : 'Thêm mới']]">
    <x-admin.card title="Thông tin chung">
        <form method="post" action="{{ $isEdit ? route('admin.products.update', $product->id) : route('admin.products.store') }}" enctype="multipart/form-data">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <div class="row">
                <div class="col-md-6">
                    <x-admin.input name="name" label="Tên sản phẩm" :value="$product?->name" required />
                    <x-admin.input name="slug" label="Slug (để trống tự tạo)" :value="$product?->slug" />
                    <div class="mb-3">
                        <label class="form-label required" for="category_id">Danh mục</label>
                        <select name="category_id" id="category_id" class="form-select" required>
                            @foreach ($categories as $cat)
                                <option value="{{ $cat->id }}" @selected((int) old('category_id', $product?->categoryId) === $cat->id)>
                                    {{ str_repeat('— ', $cat->depth) }}{{ $cat->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="brand_id">Thương hiệu</label>
                        <select name="brand_id" id="brand_id" class="form-select">
                            <option value="">— Không chọn —</option>
                            @foreach ($brands as $brand)
                                <option value="{{ $brand->id }}" @selected((int) old('brand_id', $product?->brandId) === $brand->id)>{{ $brand->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <x-admin.textarea name="short_description" label="Mô tả ngắn" :value="$product?->shortDescription" />
                    <x-admin.textarea name="description" label="Mô tả chi tiết" :value="$product?->description" />
                </div>

                <div class="col-md-6">
                    @if (! $isEdit)
                        <div class="mb-3">
                            <label class="form-label required" for="product_type">Loại sản phẩm</label>
                            <select name="product_type" id="product_type" class="form-select" required>
                                <option value="SIMPLE" @selected(old('product_type', 'SIMPLE') === 'SIMPLE')>Sản phẩm đơn giản</option>
                                <option value="VARIABLE" @selected(old('product_type') === 'VARIABLE')>Sản phẩm có biến thể</option>
                            </select>
                        </div>
                        <x-admin.input name="sku" label="SKU mặc định (để trống tự tạo)" />
                        <x-admin.input name="barcode" label="Mã vạch (Barcode)" />
                        <div class="mb-3">
                            <label class="form-label" for="unit_id">Đơn vị cơ sở</label>
                            <select name="unit_id" id="unit_id" class="form-select">
                                @foreach ($units as $unit)
                                    <option value="{{ $unit->id }}">{{ $unit->name }} ({{ $unit->symbol }})</option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div class="mb-3">
                        <label class="form-label required" for="status">Trạng thái</label>
                        <select name="status" id="status" class="form-select" required>
                            <option value="ACTIVE" @selected(old('status', $product?->status->value ?? 'ACTIVE') === 'ACTIVE')>Đang bán</option>
                            <option value="DRAFT" @selected(old('status', $product?->status->value) === 'DRAFT')>Nháp</option>
                            <option value="INACTIVE" @selected(old('status', $product?->status->value) === 'INACTIVE')>Ngừng bán</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <x-admin.checkbox name="is_featured" label="Sản phẩm nổi bật" :checked="old('is_featured', $product?->isFeatured ?? false)" />
                        <x-admin.checkbox name="track_expiry" label="Theo dõi hạn sử dụng" :checked="old('track_expiry', $product?->trackExpiry ?? true)" />
                        <x-admin.checkbox name="is_returnable" label="Cho phép đổi trả" :checked="old('is_returnable', $product?->isReturnable ?? true)" />
                    </div>

                    @if (! $isEdit)
                        <div class="mb-3">
                            <label class="form-label" for="create-images-input">Hình ảnh sản phẩm (JPG, PNG, WEBP ≤ 3 MB)</label>
                            <input
                                type="file"
                                id="create-images-input"
                                name="images[]"
                                class="form-control"
                                multiple
                                accept="image/jpeg,image/png,image/webp"
                                data-multi-preview-input="#create-images-preview"
                            >
                            <div class="form-hint">Ảnh đầu tiên sẽ được đặt làm ảnh đại diện chính.</div>
                            <div id="create-images-preview" class="d-flex flex-wrap gap-2 mt-2"></div>
                        </div>
                    @endif

                    <x-admin.input name="meta_title" label="SEO Meta Title" :value="$product?->metaTitle" />
                    <x-admin.textarea name="meta_description" label="SEO Meta Description" :value="$product?->metaDescription" />
                </div>
            </div>

            <div class="d-flex gap-2 mt-3">
                <x-admin.button type="submit" variant="primary">{{ $isEdit ? 'Lưu thông tin' : 'Tạo sản phẩm' }}</x-admin.button>
                <x-admin.button :href="route('admin.products.index')" variant="secondary">Quay lại</x-admin.button>
            </div>
        </form>
    </x-admin.card>

    @if ($isEdit)
        {{-- Phase E: Multi-Image Gallery Manager --}}
        <x-admin.card title="Hình ảnh sản phẩm ({{ count($product->images) }})" class="mt-3">
            @if (count($product->images) > 0)
                <form method="post" action="{{ route('admin.products.images.reorder', $product->id) }}" id="reorder-images-form">
                    @csrf
                    @method('PATCH')
                </form>

                <div class="row g-3 mb-3">
                    @foreach ($product->images as $img)
                        <div class="col-sm-6 col-md-4 col-lg-3">
                            <div class="card h-100 {{ $img->isPrimary ? 'border-primary' : '' }}">
                                <div class="ratio ratio-1x1 bg-light overflow-hidden border-bottom">
                                    <img
                                        src="{{ $mediaDisk->url($img->path) }}"
                                        alt="{{ $img->altText ?? $product->name }}"
                                        class="object-fit-cover w-100 h-100"
                                        id="product-img-preview-{{ $img->id }}"
                                    >
                                </div>
                                <div class="card-body p-2 d-flex flex-column gap-2">
                                    <div class="d-flex justify-content-between align-items-center">
                                        @if ($img->isPrimary)
                                            <span class="badge bg-teal text-white">Ảnh đại diện</span>
                                        @else
                                            <span class="badge bg-secondary-lt">Ảnh phụ</span>
                                        @endif
                                        <div class="d-flex align-items-center gap-1">
                                            <label class="small text-secondary mb-0" for="img-order-{{ $img->id }}">Thứ tự</label>
                                            <input
                                                type="number"
                                                id="img-order-{{ $img->id }}"
                                                name="orders[{{ $img->id }}]"
                                                value="{{ $img->sortOrder }}"
                                                min="0"
                                                form="reorder-images-form"
                                                class="form-control form-control-sm"
                                                style="width: 68px;"
                                            >
                                        </div>
                                    </div>

                                    @if (! $img->isPrimary)
                                        <form method="post" action="{{ route('admin.products.images.primary', [$product->id, $img->id]) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-sm btn-outline-primary w-100">Đặt làm ảnh chính</button>
                                        </form>
                                    @endif

                                    <form method="post" action="{{ route('admin.products.images.replace', [$product->id, $img->id]) }}" enctype="multipart/form-data" class="d-flex flex-column gap-1">
                                        @csrf
                                        <input
                                            type="file"
                                            name="image"
                                            accept="image/jpeg,image/png,image/webp"
                                            class="form-control form-control-sm"
                                            data-single-preview-target="#product-img-preview-{{ $img->id }}"
                                            required
                                        >
                                        <button type="submit" class="btn btn-sm btn-outline-secondary w-100">Thay ảnh này</button>
                                    </form>

                                    <form method="post" action="{{ route('admin.products.images.destroy', [$product->id, $img->id]) }}" onsubmit="return confirm('Xóa hình ảnh này?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger w-100">Xóa ảnh</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="mb-4">
                    <button type="submit" form="reorder-images-form" class="btn btn-outline-primary btn-sm">Lưu thứ tự hiển thị ảnh</button>
                </div>
            @else
                <p class="text-secondary mb-3">Sản phẩm chưa có hình ảnh nào. Hãy tải ảnh lên bên dưới.</p>
            @endif

            <hr class="my-3">
            <form method="post" action="{{ route('admin.products.images.store', $product->id) }}" enctype="multipart/form-data">
                @csrf
                <div class="mb-2">
                    <label class="form-label" for="upload-more-images">Tải thêm hình ảnh (JPG, PNG, WEBP ≤ 3 MB)</label>
                    <input
                        type="file"
                        id="upload-more-images"
                        name="images[]"
                        class="form-control"
                        multiple
                        accept="image/jpeg,image/png,image/webp"
                        data-multi-preview-input="#upload-more-preview"
                        required
                    >
                    <div id="upload-more-preview" class="d-flex flex-wrap gap-2 mt-2"></div>
                </div>
                <x-admin.button type="submit" variant="primary" size="sm">Tải ảnh lên</x-admin.button>
            </form>
        </x-admin.card>

        {{-- Phase H: Directional Related Products Manager --}}
        <x-admin.card title="Sản phẩm liên quan ({{ count($relatedProducts) }})" class="mt-3">
            <p class="text-secondary small mb-3">
                Quan hệ <strong>1 chiều</strong>: sản phẩm hiện tại gợi ý các sản phẩm bên dưới trên trang chi tiết (không tự động gợi ý ngược lại). Các sản phẩm ngừng bán hoặc đã xóa tạm vẫn được giữ lịch sử tại đây nhưng tự động ẩn ngoài trang khách.
            </p>

            @if (count($relatedProducts) > 0)
                <form method="post" action="{{ route('admin.products.related.reorder', $product->id) }}" id="reorder-related-form">
                    @csrf
                    @method('PATCH')
                </form>

                <x-admin.table>
                    <thead>
                        <tr>
                            <th>Sản phẩm gợi ý</th>
                            <th>Trạng thái</th>
                            <th style="width: 120px;">Thứ tự</th>
                            <th class="text-end">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($relatedProducts as $link)
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        @if ($link->primaryImagePath)
                                            <img src="{{ $mediaDisk->url($link->primaryImagePath) }}" alt="" style="width: 40px; height: 40px; object-fit: cover; border-radius: 6px;">
                                        @endif
                                        <div>
                                            <div class="fw-semibold">{{ $link->relatedProductName }}</div>
                                            <div class="small text-secondary">#{{ $link->relatedProductId }} · <code>{{ $link->relatedProductSlug }}</code></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    @if ($link->isSoftDeleted)
                                        <span class="badge bg-red-lt">Đã xóa tạm (ẩn storefront)</span>
                                    @elseif ($link->relatedProductStatus->value === 'ACTIVE')
                                        <span class="badge bg-green-lt">Đang bán</span>
                                    @else
                                        <span class="badge bg-yellow-lt">{{ $link->relatedProductStatus->label() }} (ẩn storefront)</span>
                                    @endif
                                </td>
                                <td>
                                    <input
                                        type="number"
                                        name="orders[{{ $link->relatedProductId }}]"
                                        value="{{ $link->sortOrder }}"
                                        min="0"
                                        form="reorder-related-form"
                                        class="form-control form-control-sm"
                                    >
                                </td>
                                <td class="text-end">
                                    <form method="post" action="{{ route('admin.products.related.destroy', [$product->id, $link->relatedProductId]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Gỡ bỏ</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-admin.table>

                <div class="mt-2 mb-3">
                    <button type="submit" form="reorder-related-form" class="btn btn-outline-primary btn-sm">Lưu thứ tự sản phẩm liên quan</button>
                </div>
            @else
                <p class="text-secondary mb-3">Chưa cấu hình sản phẩm liên quan nào (khu vực "Sản phẩm liên quan" sẽ tự động ẩn ngoài storefront).</p>
            @endif

            <hr class="my-3">
            @if (count($relatedCandidates) === 0)
                <p class="text-secondary small mb-0">Tất cả sản phẩm khác đang hoạt động đã nằm trong danh sách sản phẩm liên quan.</p>
            @else
                <form method="post" action="{{ route('admin.products.related.store', $product->id) }}" id="bulk-related-form">
                    @csrf
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <label class="form-label mb-0 fw-semibold" for="related-candidate-search">
                            Thêm nhiều sản phẩm liên quan cùng lúc
                        </label>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-azure-lt" id="related-selected-count">Đã chọn: 0</span>
                            <button type="button" class="btn btn-sm btn-ghost-secondary" id="related-select-visible">Chọn đang hiển thị</button>
                            <button type="button" class="btn btn-sm btn-ghost-secondary" id="related-clear-all">Bỏ chọn</button>
                        </div>
                    </div>

                    <input
                        type="search"
                        id="related-candidate-search"
                        class="form-control form-control-sm mb-2"
                        placeholder="Lọc nhanh theo tên hoặc mã sản phẩm..."
                        autocomplete="off"
                    >

                    @error('related_product_ids')
                        <div class="text-danger small mb-2">{{ $message }}</div>
                    @enderror

                    <div class="border rounded p-2 mb-2" style="max-height: 220px; overflow-y: auto;" id="related-candidates-list">
                        <div class="row g-1">
                            @foreach ($relatedCandidates as $cand)
                                <div class="col-md-6 js-related-candidate-item" data-search="{{ mb_strtolower('#'.$cand['id'].' '.$cand['name']) }}">
                                    <label class="form-check border rounded px-2 py-1 m-0 d-flex align-items-center gap-2 bg-white">
                                        <input
                                            type="checkbox"
                                            class="form-check-input m-0 js-related-checkbox"
                                            name="related_product_ids[]"
                                            value="{{ $cand['id'] }}"
                                        >
                                        <span class="form-check-label small text-truncate" title="{{ $cand['name'] }}">
                                            <span class="text-secondary">#{{ $cand['id'] }}</span> — {{ $cand['name'] }}
                                        </span>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <x-admin.button type="submit" variant="primary" size="sm" icon="ti-plus">Thêm các sản phẩm đã chọn</x-admin.button>
                </form>
            @endif
        </x-admin.card>

        <x-admin.card title="Biến thể sản phẩm ({{ count($product->variants) }})" class="mt-3">
            <x-admin.table>
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Tên biến thể / Thuộc tính</th>
                        <th>Đơn vị &amp; Mã vạch</th>
                        <th>Trạng thái</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($product->variants as $variant)
                        <tr>
                            <td><code>{{ $variant->sku }}</code> @if ($variant->isDefault)<span class="badge bg-teal-lt">Mặc định</span>@endif</td>
                            <td>
                                <div class="fw-semibold">{{ $variant->name ?? 'Mặc định' }}</div>
                                @if ($variant->attributes !== [])
                                    <div class="small text-secondary">
                                        @foreach ($variant->attributes as $k => $v)
                                            <span class="me-2">{{ $k }}: <strong>{{ $v }}</strong></span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td>
                                @foreach ($variant->units as $u)
                                    <div class="small">
                                        <strong>{{ $u->unitName }}</strong> (x{{ $u->conversionFactor }})
                                        @if ($u->barcodes !== [])
                                            — Barcode: <code>{{ implode(', ', $u->barcodes) }}</code>
                                        @endif
                                    </div>
                                @endforeach
                            </td>
                            <td><span class="badge {{ $variant->status->value === 'ACTIVE' ? 'bg-green-lt' : 'bg-red-lt' }}">{{ $variant->status->label() }}</span></td>
                            <td class="text-end">
                                @if (count($product->variants) > 1)
                                    <form method="post" action="{{ route('admin.products.variants.destroy', [$product->id, $variant->id]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <x-admin.button type="submit" variant="danger" size="sm">Xóa</x-admin.button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-admin.table>

            <hr class="my-4">
            <div class="row">
                <div class="col-md-6">
                    <h4>Thêm biến thể thủ công</h4>
                    <form method="post" action="{{ route('admin.products.variants.store', $product->id) }}">
                        @csrf
                        <x-admin.input name="sku" label="SKU" required />
                        <x-admin.input name="name" label="Tên biến thể" />
                        <x-admin.input name="barcode" label="Mã vạch" />
                        <x-admin.button type="submit" variant="outline">Thêm biến thể</x-admin.button>
                    </form>
                </div>
                <div class="col-md-6">
                    <h4>Sinh biến thể từ thuộc tính</h4>
                    @if ($isCategoryAttributeScoped)
                        <div class="small text-secondary mb-2">
                            Đang chỉ hiển thị các thuộc tính áp dụng cho danh mục <strong>{{ $product->categoryName }}</strong>
                            (<a href="{{ route('admin.categories.edit', $product->categoryId) }}">Cấu hình thuộc tính danh mục</a>).
                        </div>
                    @endif
                    <form method="post" action="{{ route('admin.products.variants.generate', $product->id) }}">
                        @csrf
                        @foreach ($attributes as $attr)
                            @if ($attr->isVariantDefining && $attr->values !== [])
                                <div class="mb-2">
                                    <div class="fw-semibold small mb-1">{{ $attr->name }}</div>
                                    <div class="d-flex flex-wrap gap-2">
                                        @foreach ($attr->values as $val)
                                            <label class="form-check form-check-inline">
                                                <input class="form-check-input" type="checkbox" name="attributes[{{ $attr->id }}][]" value="{{ $val->id }}">
                                                <span class="form-check-label">{{ $val->value }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @endforeach
                        <x-admin.button type="submit" variant="primary" class="mt-2">Tạo tổ hợp biến thể</x-admin.button>
                    </form>
                </div>
            </div>
        </x-admin.card>

        {{-- Batch SC-1: Packaging / Multi-Unit Management per Variant --}}
        <x-admin.card title="Đơn vị tính & Đóng gói bán hàng" class="mt-3">
            <p class="text-secondary small mb-3">
                Mỗi biến thể có 1 <strong>đơn vị cơ sở</strong> (hệ số <code>1</code>). Bạn có thể thêm các đơn vị đóng gói khác (ví dụ: <strong>Lốc 6</strong> hệ số <code>6</code>, <strong>Thùng 24</strong> hệ số <code>24</code>) để đặt giá, nhập kho và thực hiện chuyển đổi đơn vị tồn kho (tách/gộp thùng ↔ chai) độc lập. Hệ số quy đổi sẽ tự động khóa khi đơn vị đã phát sinh lịch sử kho hoặc bán hàng.
            </p>

            @foreach ($product->variants as $variant)
                @php
                    $basisUnit = collect($variant->units)->first(fn ($unitItem) => $unitItem->isBasis);
                    $basisLabel = $basisUnit?->unitName ?? 'đơn vị cơ sở';
                    $usedUnitIds = array_map(static fn ($unitItem): int => $unitItem->unitId, $variant->units);
                    $availableUnits = array_values(array_filter($units, static fn ($u): bool => ! in_array($u->id, $usedUnitIds, true)));
                @endphp

                <div class="border rounded p-3 mb-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div>
                            <strong>{{ $variant->name ?? 'Biến thể mặc định' }}</strong>
                            <code class="ms-2">{{ $variant->sku }}</code>
                            @if ($variant->isDefault)
                                <span class="badge bg-teal-lt ms-1">Mặc định</span>
                            @endif
                        </div>
                        <span class="small text-secondary">Đơn vị cơ sở: <strong>{{ $basisLabel }} (x1)</strong></span>
                    </div>

                    <div class="table-responsive mb-3">
                        <table class="table table-sm table-vcenter mb-0">
                            <thead>
                                <tr>
                                    <th>Đơn vị</th>
                                    <th style="width: 150px;">Hệ số (theo {{ $basisLabel }})</th>
                                    <th style="width: 170px;">SKU riêng</th>
                                    <th>Mã vạch</th>
                                    <th>Kênh áp dụng &amp; Trạng thái</th>
                                    <th class="text-end" style="width: 90px;">Lưu</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($variant->units as $u)
                                    @php
                                        $isFactorLocked = $u->isBasis || in_array($u->id, $lockedUnitIds, true);
                                        $updateFormId = 'update-unit-form-'.$u->id;
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="fw-semibold">{{ $u->unitName }} <span class="text-secondary small">({{ $u->unitSymbol }})</span></div>
                                            @if ($u->isBasis)
                                                <span class="badge bg-teal-lt">Đơn vị cơ sở</span>
                                            @elseif ($isFactorLocked)
                                                <span class="badge bg-yellow-lt" title="Đơn vị đã phát sinh giao dịch kho/bán hàng nên không thể đổi hệ số">Đã khóa hệ số</span>
                                            @endif
                                        </td>
                                        <td>
                                            <form id="{{ $updateFormId }}" method="post" action="{{ route('admin.products.units.update', [$product->id, $u->id]) }}">
                                                @csrf
                                                @method('PATCH')
                                            </form>
                                            <input
                                                type="number"
                                                name="conversion_factor"
                                                value="{{ $u->conversionFactor }}"
                                                min="1"
                                                max="100000"
                                                form="{{ $updateFormId }}"
                                                class="form-control form-control-sm"
                                                @disabled($isFactorLocked)
                                            >
                                        </td>
                                        <td>
                                            <input
                                                type="text"
                                                name="sku"
                                                value="{{ $u->sku }}"
                                                maxlength="64"
                                                placeholder="Mặc định theo biến thể"
                                                form="{{ $updateFormId }}"
                                                class="form-control form-control-sm"
                                            >
                                        </td>
                                        <td>
                                            @if ($u->barcodes !== [])
                                                <div class="small mb-1">
                                                    @foreach ($u->barcodes as $bc)
                                                        <code class="me-1">{{ $bc }}</code>
                                                    @endforeach
                                                </div>
                                            @else
                                                <div class="small text-secondary mb-1">Chưa có mã vạch</div>
                                            @endif
                                            <form method="post" action="{{ route('admin.products.units.barcodes.store', [$product->id, $u->id]) }}" class="d-flex gap-1">
                                                @csrf
                                                <input type="text" name="barcode" class="form-control form-control-sm" placeholder="Thêm barcode..." maxlength="64" required style="max-width: 150px;">
                                                <button type="submit" class="btn btn-sm btn-outline-secondary">+</button>
                                            </form>
                                        </td>
                                        <td>
                                            <div class="d-flex flex-wrap gap-3 small">
                                                <label class="form-check form-check-inline m-0">
                                                    <input type="hidden" name="is_sellable_online" value="0" form="{{ $updateFormId }}">
                                                    <input class="form-check-input" type="checkbox" name="is_sellable_online" value="1" form="{{ $updateFormId }}" @checked($u->isSellableOnline)>
                                                    <span class="form-check-label">Online</span>
                                                </label>
                                                <label class="form-check form-check-inline m-0">
                                                    <input type="hidden" name="is_sellable_pos" value="0" form="{{ $updateFormId }}">
                                                    <input class="form-check-input" type="checkbox" name="is_sellable_pos" value="1" form="{{ $updateFormId }}" @checked($u->isSellablePos)>
                                                    <span class="form-check-label">POS</span>
                                                </label>
                                                <label class="form-check form-check-inline m-0">
                                                    <input type="hidden" name="is_purchasable" value="0" form="{{ $updateFormId }}">
                                                    <input class="form-check-input" type="checkbox" name="is_purchasable" value="1" form="{{ $updateFormId }}" @checked($u->isPurchasable)>
                                                    <span class="form-check-label">Nhập mua</span>
                                                </label>
                                                <label class="form-check form-check-inline m-0">
                                                    <input type="hidden" name="is_active" value="0" form="{{ $updateFormId }}">
                                                    <input class="form-check-input" type="checkbox" name="is_active" value="1" form="{{ $updateFormId }}" @checked($u->isActive)>
                                                    <span class="form-check-label">Hoạt động</span>
                                                </label>
                                            </div>
                                        </td>
                                        <td class="text-end">
                                            <button type="submit" form="{{ $updateFormId }}" class="btn btn-sm btn-outline-primary">Lưu</button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($availableUnits !== [])
                        <form method="post" action="{{ route('admin.products.variants.units.store', [$product->id, $variant->id]) }}" class="row g-2 align-items-end bg-light-lt p-2 rounded">
                            @csrf
                            <div class="col-md-3">
                                <label class="form-label small mb-1" for="add-unit-{{ $variant->id }}">Thêm đơn vị đóng gói</label>
                                <select name="unit_id" id="add-unit-{{ $variant->id }}" class="form-select form-select-sm" required>
                                    <option value="">— Chọn đơn vị —</option>
                                    @foreach ($availableUnits as $unitOption)
                                        <option value="{{ $unitOption->id }}">{{ $unitOption->name }} ({{ $unitOption->symbol }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-1" for="add-factor-{{ $variant->id }}">Hệ số (1 ĐV = ? {{ $basisLabel }})</label>
                                <input type="number" name="conversion_factor" id="add-factor-{{ $variant->id }}" class="form-control form-control-sm" min="1" max="100000" value="24" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-1" for="add-sku-{{ $variant->id }}">SKU riêng (tuỳ chọn)</label>
                                <input type="text" name="sku" id="add-sku-{{ $variant->id }}" class="form-control form-control-sm" maxlength="64" placeholder="VD: SKU-THUNG">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-1" for="add-barcode-{{ $variant->id }}">Barcode (tuỳ chọn)</label>
                                <input type="text" name="barcode" id="add-barcode-{{ $variant->id }}" class="form-control form-control-sm" maxlength="64" placeholder="Mã vạch đơn vị">
                            </div>
                            <div class="col-md-3 d-flex flex-column gap-1">
                                <div class="d-flex gap-2 small">
                                    <label class="form-check m-0">
                                        <input type="hidden" name="is_sellable_online" value="0">
                                        <input class="form-check-input" type="checkbox" name="is_sellable_online" value="1" checked>
                                        <span class="form-check-label">Online</span>
                                    </label>
                                    <label class="form-check m-0">
                                        <input type="hidden" name="is_sellable_pos" value="0">
                                        <input class="form-check-input" type="checkbox" name="is_sellable_pos" value="1" checked>
                                        <span class="form-check-label">POS</span>
                                    </label>
                                    <label class="form-check m-0">
                                        <input type="hidden" name="is_purchasable" value="0">
                                        <input class="form-check-input" type="checkbox" name="is_purchasable" value="1" checked>
                                        <span class="form-check-label">Nhập</span>
                                    </label>
                                </div>
                                <button type="submit" class="btn btn-sm btn-primary w-100">Thêm đơn vị</button>
                            </div>
                        </form>
                    @else
                        <div class="small text-secondary">Biến thể này đã khai báo tất cả đơn vị tính hiện có trong danh mục.</div>
                    @endif
                </div>
            @endforeach
        </x-admin.card>

        @if (auth('admin')->user()?->can('pricing.view'))
            @php
                $priceListMap = collect($activePriceLists)->keyBy('id');
                $canManagePricing = auth('admin')->user()?->can('pricing.manage') ?? false;
            @endphp
            <x-admin.card title="Thiết lập giá bán nhanh" class="mt-3">
                <p class="text-secondary small mb-3">
                    Xem và cập nhật nhanh giá bán hiện hành cho từng biến thể / đơn vị của sản phẩm này trên các bảng giá đang hoạt động. Mọi thay đổi đều lưu lịch sử giá và nhật ký kiểm toán.
                </p>

                <div class="table-responsive mb-3">
                    <table class="table table-sm table-vcenter">
                        <thead>
                            <tr>
                                <th>Biến thể / Đơn vị</th>
                                <th>SKU</th>
                                @foreach ($activePriceLists as $pl)
                                    <th>
                                        <a href="{{ route('admin.price-lists.edit', $pl->id) }}" class="text-reset text-decoration-none">
                                            {{ $pl->name }} <span class="text-secondary small">({{ $pl->code }})</span>
                                        </a>
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($product->variants as $variant)
                                @foreach ($variant->units as $u)
                                    @php
                                        $unitItems = $currentPricesByUnit[$u->id] ?? [];
                                        $byList = [];
                                        foreach ($unitItems as $pli) {
                                            $byList[$pli->priceListId][] = $pli;
                                        }
                                    @endphp
                                    <tr>
                                        <td>
                                            <span class="fw-semibold">{{ $variant->name ?: 'Mặc định' }}</span>
                                            <span class="text-secondary">· {{ $u->unitName }}</span>
                                            @if ($u->conversionFactor > 1)
                                                <span class="badge bg-azure-lt ms-1">×{{ $u->conversionFactor }}</span>
                                            @endif
                                        </td>
                                        <td><code>{{ $u->sku ?: $variant->sku }}</code></td>
                                        @foreach ($activePriceLists as $pl)
                                            <td>
                                                @php $tiers = $byList[$pl->id] ?? []; @endphp
                                                @if ($tiers === [])
                                                    <span class="text-secondary small">Chưa đặt giá</span>
                                                @else
                                                    @foreach ($tiers as $tier)
                                                        <div class="small">
                                                            <strong class="text-primary">@money($tier->price)</strong>
                                                            @if ($tier->minQuantity > 1)
                                                                <span class="text-secondary">(SL ≥ {{ $tier->minQuantity }})</span>
                                                            @endif
                                                        </div>
                                                    @endforeach
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($canManagePricing && count($activePriceLists) > 0)
                    <hr class="my-3">
                    <form method="post" action="{{ route('admin.products.quick-price', $product->id) }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-3">
                            <label class="form-label required small mb-1" for="quick-price-list">Bảng giá</label>
                            <select name="price_list_id" id="quick-price-list" class="form-select form-select-sm" required>
                                @foreach ($activePriceLists as $pl)
                                    <option value="{{ $pl->id }}" @selected((int) old('price_list_id') === $pl->id)>
                                        {{ $pl->name }} ({{ $pl->code }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label required small mb-1" for="quick-price-unit">Biến thể / Đơn vị bán</label>
                            <select name="product_variant_unit_id" id="quick-price-unit" class="form-select form-select-sm" required>
                                @foreach ($product->variants as $variant)
                                    @foreach ($variant->units as $u)
                                        <option value="{{ $u->id }}" @selected((int) old('product_variant_unit_id') === $u->id)>
                                            {{ $variant->name ?: 'Mặc định' }} — {{ $u->unitName }} [{{ $u->sku ?: $variant->sku }}]
                                        </option>
                                    @endforeach
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-1">
                            <label class="form-label small mb-1" for="quick-price-min-qty">Từ SL</label>
                            <input type="number" name="min_quantity" id="quick-price-min-qty" class="form-control form-control-sm" value="{{ old('min_quantity', 1) }}" min="1" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label required small mb-1" for="quick-price-amount">Đơn giá (VND)</label>
                            <input type="number" name="price" id="quick-price-amount" class="form-control form-control-sm" value="{{ old('price') }}" min="0" required placeholder="VD: 15000">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-1" for="quick-price-reason">Lý do (tùy chọn)</label>
                            <input type="text" name="change_reason" id="quick-price-reason" class="form-control form-control-sm" value="{{ old('change_reason') }}" maxlength="255" placeholder="Cập nhật giá">
                        </div>
                        <div class="col-md-1">
                            <button type="submit" class="btn btn-sm btn-primary w-100">Lưu giá</button>
                        </div>
                    </form>
                @endif
            </x-admin.card>
        @endif
    @endif

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                document.querySelectorAll('[data-multi-preview-input]').forEach(function (input) {
                    input.addEventListener('change', function () {
                        var selector = input.getAttribute('data-multi-preview-input');
                        var container = selector ? document.querySelector(selector) : null;
                        if (!container) return;
                        container.innerHTML = '';
                        Array.from(input.files || []).forEach(function (file) {
                            if (!file.type || file.type.indexOf('image/') !== 0) return;
                            var reader = new FileReader();
                            reader.onload = function (e) {
                                var img = document.createElement('img');
                                img.src = e.target.result;
                                img.alt = file.name;
                                img.style.width = '72px';
                                img.style.height = '72px';
                                img.style.objectFit = 'cover';
                                img.style.borderRadius = '6px';
                                img.style.border = '1px solid #d1d5db';
                                container.appendChild(img);
                            };
                            reader.readAsDataURL(file);
                        });
                    });
                });

                document.querySelectorAll('[data-single-preview-target]').forEach(function (input) {
                    input.addEventListener('change', function () {
                        var targetSelector = input.getAttribute('data-single-preview-target');
                        var img = targetSelector ? document.querySelector(targetSelector) : null;
                        var file = input.files && input.files[0];
                        if (!img || !file || !file.type || file.type.indexOf('image/') !== 0) return;
                        var reader = new FileReader();
                        reader.onload = function (e) {
                            img.src = e.target.result;
                        };
                        reader.readAsDataURL(file);
                    });
                });

                // Bulk Related Products filter & selection counter
                var relSearch = document.getElementById('related-candidate-search');
                var relItems = Array.from(document.querySelectorAll('.js-related-candidate-item'));
                var relCheckboxes = Array.from(document.querySelectorAll('.js-related-checkbox'));
                var relCountBadge = document.getElementById('related-selected-count');

                function updateRelatedCount() {
                    if (!relCountBadge) return;
                    var count = relCheckboxes.filter(function (cb) { return cb.checked; }).length;
                    relCountBadge.textContent = 'Đã chọn: ' + count;
                }

                if (relSearch) {
                    relSearch.addEventListener('input', function () {
                        var kw = relSearch.value.trim().toLowerCase();
                        relItems.forEach(function (item) {
                            var hay = item.getAttribute('data-search') || '';
                            item.classList.toggle('d-none', kw !== '' && hay.indexOf(kw) === -1);
                        });
                    });
                }

                relCheckboxes.forEach(function (cb) {
                    cb.addEventListener('change', updateRelatedCount);
                });

                document.getElementById('related-select-visible')?.addEventListener('click', function () {
                    relItems.forEach(function (item) {
                        if (!item.classList.contains('d-none')) {
                            var cb = item.querySelector('.js-related-checkbox');
                            if (cb) cb.checked = true;
                        }
                    });
                    updateRelatedCount();
                });

                document.getElementById('related-clear-all')?.addEventListener('click', function () {
                    relCheckboxes.forEach(function (cb) { cb.checked = false; });
                    updateRelatedCount();
                });
            });
        </script>
    @endpush
</x-layouts.admin>
