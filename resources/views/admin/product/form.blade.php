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
            <form method="post" action="{{ route('admin.products.related.store', $product->id) }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-7">
                    <label class="form-label" for="related_product_id">Thêm sản phẩm liên quan</label>
                    <select name="related_product_id" id="related_product_id" class="form-select" required>
                        <option value="">— Chọn sản phẩm —</option>
                        @foreach ($relatedCandidates as $cand)
                            <option value="{{ $cand['id'] }}">#{{ $cand['id'] }} — {{ $cand['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="related_sort_order">Thứ tự</label>
                    <input type="number" name="sort_order" id="related_sort_order" class="form-control" min="0" placeholder="Tự động">
                </div>
                <div class="col-md-3">
                    <x-admin.button type="submit" variant="primary" class="w-100">Thêm gợi ý</x-admin.button>
                </div>
            </form>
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
            });
        </script>
    @endpush
</x-layouts.admin>
