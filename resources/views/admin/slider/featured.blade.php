@php($canManage = auth('admin')->user()?->can('slider.manage'))
<x-layouts.admin title="Nội dung nổi bật" :breadcrumbs="[['label' => 'Nội dung'], ['label' => 'Nổi bật']]">
    @include('admin.slider._tabs', ['active' => 'featured'])

    <x-admin.card title="Danh mục nổi bật trên trang chủ">
        <form method="post" action="{{ route('admin.featured.categories') }}">
            @csrf @method('PUT')
            <x-admin.table>
                <thead><tr><th style="width: 90px;">Nổi bật</th><th>Danh mục</th><th style="width: 140px;">Thứ tự</th></tr></thead>
                <tbody>
                    @foreach ($categories as $category)
                        <tr>
                            <td><input type="checkbox" class="form-check-input" name="featured[]" value="{{ $category->id }}" @checked($category->isFeatured) @disabled(! $canManage)></td>
                            <td>{{ str_repeat('— ', $category->depth) }}{{ $category->name }} @unless ($category->isActive)<span class="badge bg-secondary-lt">Ẩn</span>@endunless</td>
                            <td><input type="number" min="0" class="form-control form-control-sm" name="order[{{ $category->id }}]" value="{{ $category->featuredSortOrder }}" @disabled(! $canManage)></td>
                        </tr>
                    @endforeach
                </tbody>
            </x-admin.table>
            @if ($canManage)
                <x-admin.button type="submit" variant="primary" class="mt-3">Lưu danh mục nổi bật</x-admin.button>
            @endif
        </form>
    </x-admin.card>

    <x-admin.card title="Sản phẩm nổi bật trên trang chủ" class="mt-3">
        <form method="get" class="d-flex gap-2 mb-3">
            <input type="search" name="q" class="form-control" placeholder="Tìm theo tên, SKU hoặc mã vạch" value="{{ $q }}">
            <x-admin.button type="submit" variant="outline">Tìm</x-admin.button>
        </form>
        <form method="post" action="{{ route('admin.featured.products') }}">
            @csrf @method('PUT')
            <input type="hidden" name="q" value="{{ $q }}">
            <x-admin.table>
                <thead><tr><th style="width: 90px;">Nổi bật</th><th>Sản phẩm</th><th>Danh mục</th><th style="width: 140px;">Thứ tự</th></tr></thead>
                <tbody>
                    @forelse ($products as $product)
                        <tr>
                            <td>
                                <input type="hidden" name="shown[]" value="{{ $product->id }}">
                                <input type="checkbox" class="form-check-input" name="featured[]" value="{{ $product->id }}" @checked($product->isFeatured) @disabled(! $canManage)>
                            </td>
                            <td>{{ $product->name }} @if ($product->status->value !== 'ACTIVE')<span class="badge bg-secondary-lt">{{ $product->status->value }}</span>@endif</td>
                            <td class="text-secondary">{{ $product->categoryName }}</td>
                            <td><input type="number" min="0" class="form-control form-control-sm" name="order[{{ $product->id }}]" value="{{ $product->featuredSortOrder }}" @disabled(! $canManage)></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-secondary py-4">Không có sản phẩm.</td></tr>
                    @endforelse
                </tbody>
            </x-admin.table>
            <small class="text-secondary d-block mt-2">Hiển thị tối đa 100 sản phẩm (nổi bật trước); dùng ô tìm kiếm để tìm sản phẩm khác.</small>
            @if ($canManage)
                <x-admin.button type="submit" variant="primary" class="mt-3">Lưu sản phẩm nổi bật</x-admin.button>
            @endif
        </form>
    </x-admin.card>
</x-layouts.admin>
