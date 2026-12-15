@php
    $mediaDisk = config('filesystems.media_disk', 'public');
@endphp
<x-layouts.admin title="Danh mục sản phẩm" :breadcrumbs="[['label' => 'Hàng hóa'], ['label' => 'Danh mục']]">
    <x-slot:actions>
        @if (auth('admin')->user()?->can('category.manage'))
            <x-admin.button :href="route('admin.categories.create')" variant="primary" icon="ti-plus">Thêm danh mục</x-admin.button>
        @endif
    </x-slot:actions>

    <x-admin.card>
        <x-admin.table>
            <thead>
                <tr>
                    <th>Tên danh mục</th>
                    <th>Slug</th>
                    <th>Thứ tự</th>
                    <th>Nổi bật</th>
                    <th>Trạng thái</th>
                    <th class="text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($categories as $category)
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2" style="padding-left: {{ $category->depth * 20 }}px;">
                                @if ($category->depth > 0)
                                    <i class="ti ti-corner-down-right text-secondary"></i>
                                @endif
                                <span class="avatar avatar-sm rounded border bg-light flex-shrink-0 overflow-hidden">
                                    @if ($category->imagePath)
                                        <img
                                            src="{{ Storage::disk($mediaDisk)->url($category->imagePath) }}"
                                            alt="{{ $category->name }}"
                                            style="width: 100%; height: 100%; object-fit: cover;"
                                        >
                                    @else
                                        <i class="ti ti-category text-secondary"></i>
                                    @endif
                                </span>
                                <div>
                                    <span class="fw-semibold">{{ $category->name }}</span>
                                    @if ($category->bannerPath)
                                        <span class="badge bg-azure-lt ms-1" title="Đã có ảnh banner">Banner</span>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td><code>{{ $category->slug }}</code></td>
                        <td>{{ $category->sortOrder }}</td>
                        <td>
                            @if ($category->isFeatured)
                                <span class="badge bg-yellow-lt">Nổi bật ({{ $category->featuredSortOrder }})</span>
                            @else
                                <span class="text-secondary">—</span>
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $category->isActive ? 'bg-green-lt' : 'bg-red-lt' }}">
                                {{ $category->isActive ? 'Hoạt động' : 'Ẩn' }}
                            </span>
                        </td>
                        <td class="text-end text-nowrap">
                            @if ($category->isActive && Route::has('categories.show'))
                                <a
                                    href="{{ route('categories.show', $category->slug) }}"
                                    target="_blank"
                                    rel="noopener"
                                    class="btn btn-sm btn-ghost-secondary"
                                    title="Xem trang danh mục trên website"
                                >
                                    <i class="ti ti-external-link"></i>
                                </a>
                            @endif
                            @if (auth('admin')->user()?->can('category.manage'))
                                <x-admin.button :href="route('admin.categories.edit', $category->id)" variant="outline" size="sm">Sửa</x-admin.button>
                                <form method="post" action="{{ route('admin.categories.destroy', $category->id) }}" class="d-inline" onsubmit="return confirm('Bạn có chắc muốn xóa danh mục này?');">
                                    @csrf
                                    @method('DELETE')
                                    <x-admin.button type="submit" variant="danger" size="sm">Xóa</x-admin.button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">Chưa có danh mục nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
