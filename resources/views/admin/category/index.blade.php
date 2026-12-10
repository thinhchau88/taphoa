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
                            <span style="padding-left: {{ $category->depth * 20 }}px;">
                                @if ($category->depth > 0)
                                    <i class="ti ti-corner-down-right text-secondary me-1"></i>
                                @endif
                                <span class="fw-semibold">{{ $category->name }}</span>
                            </span>
                        </td>
                        <td><code>{{ $category->slug }}</code></td>
                        <td>{{ $category->sort_order }}</td>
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
                        <td class="text-end">
                            @if (auth('admin')->user()?->can('category.manage'))
                                <x-admin.button :href="route('admin.categories.edit', $category->id)" variant="outline" size="sm">Sửa</x-admin.button>
                                <form method="post" action="{{ route('admin.categories.destroy', $category->id) }}" class="d-inline">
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
