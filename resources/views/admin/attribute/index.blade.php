<x-layouts.admin title="Thuộc tính sản phẩm" :breadcrumbs="[['label' => 'Hàng hóa'], ['label' => 'Thuộc tính']]">
    <div class="row row-cards">
        @if (auth('admin')->user()?->can('products.create'))
            <div class="col-md-4">
                <x-admin.card title="Tạo thuộc tính mới">
                    <form method="post" action="{{ route('admin.attributes.store') }}">
                        @csrf
                        <x-admin.input name="name" label="Tên thuộc tính" required placeholder="Hương vị, Kích cỡ, Màu sắc..." />
                        <x-admin.input name="code" label="Mã (để trống tự tạo)" placeholder="FLAVOR" />
                        <x-admin.checkbox name="is_variant_defining" label="Dùng để tạo biến thể" :checked="true" />
                        <x-admin.checkbox name="is_filterable" label="Dùng để lọc trên website" />
                        <x-admin.checkbox name="is_visible" label="Hiển thị trên trang sản phẩm" :checked="true" />
                        <div class="mt-3">
                            <x-admin.button type="submit" variant="primary">Tạo thuộc tính</x-admin.button>
                        </div>
                    </form>
                </x-admin.card>
            </div>
        @endif

        <div class="col-md-8">
            <x-admin.card title="Danh sách thuộc tính & Giá trị">
                @forelse ($attributes as $attribute)
                    <div class="border rounded p-3 mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div>
                                <strong>{{ $attribute->name }}</strong>
                                <code class="ms-1">{{ $attribute->code }}</code>
                                @if ($attribute->isVariantDefining)
                                    <span class="badge bg-teal-lt ms-1">Phân loại biến thể</span>
                                @endif
                            </div>
                            @if (auth('admin')->user()?->can('products.update'))
                                <form method="post" action="{{ route('admin.attributes.destroy', $attribute->id) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-admin.button type="submit" variant="danger" size="sm">Xóa</x-admin.button>
                                </form>
                            @endif
                        </div>

                        <div class="d-flex flex-wrap gap-2 mb-2">
                            @foreach ($attribute->values as $val)
                                <span class="badge bg-azure-lt d-inline-flex align-items-center gap-1">
                                    {{ $val->value }}
                                    @if (auth('admin')->user()?->can('products.update'))
                                        <form method="post" action="{{ route('admin.attributes.values.destroy', [$attribute->id, $val->id]) }}" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn-close btn-close-sm" style="font-size: 0.55rem;" aria-label="Xóa"></button>
                                        </form>
                                    @endif
                                </span>
                            @endforeach
                        </div>

                        @if (auth('admin')->user()?->can('products.update'))
                            <form method="post" action="{{ route('admin.attributes.values.store', $attribute->id) }}" class="row g-2 align-items-end">
                                @csrf
                                <div class="col-md-6">
                                    <input type="text" name="value" class="form-control form-control-sm" placeholder="Thêm giá trị mới (vd: Dâu, 500ml...)" required>
                                </div>
                                <div class="col-auto">
                                    <x-admin.button type="submit" variant="outline" size="sm">Thêm giá trị</x-admin.button>
                                </div>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="text-secondary mb-0">Chưa có thuộc tính nào.</p>
                @endforelse
            </x-admin.card>
        </div>
    </div>
</x-layouts.admin>
