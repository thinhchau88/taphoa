@php
    $isEdit = $product !== null;
    $title = $isEdit ? 'Sản phẩm: '.$product->name : 'Thêm sản phẩm mới';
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

                    <x-admin.input name="images[]" type="file" label="Hình ảnh sản phẩm" multiple accept="image/*" />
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
        <x-admin.card title="Biến thể sản phẩm ({{ count($product->variants) }})" class="mt-3">
            <x-admin.table>
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Tên biến thể / Thuộc tính</th>
                        <th>Đơn vị & Mã vạch</th>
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
</x-layouts.admin>
