<x-layouts.admin title="Thương hiệu" :breadcrumbs="[['label' => 'Hàng hóa'], ['label' => 'Thương hiệu']]">
    <x-slot:actions>
        @if (auth('admin')->user()?->can('brand.manage'))
            <x-admin.button :href="route('admin.brands.create')" variant="primary" icon="ti-plus">Thêm thương hiệu</x-admin.button>
        @endif
    </x-slot:actions>

    <x-admin.card>
        <x-admin.table>
            <thead>
                <tr>
                    <th>Tên thương hiệu</th>
                    <th>Slug</th>
                    <th>Thứ tự</th>
                    <th>Trạng thái</th>
                    <th class="text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($brands as $brand)
                    <tr>
                        <td class="fw-semibold">{{ $brand->name }}</td>
                        <td><code>{{ $brand->slug }}</code></td>
                        <td>{{ $brand->sortOrder }}</td>
                        <td>
                            <span class="badge {{ $brand->isActive ? 'bg-green-lt' : 'bg-red-lt' }}">
                                {{ $brand->isActive ? 'Hoạt động' : 'Ẩn' }}
                            </span>
                        </td>
                        <td class="text-end">
                            @if (auth('admin')->user()?->can('brand.manage'))
                                <x-admin.button :href="route('admin.brands.edit', $brand->id)" variant="outline" size="sm">Sửa</x-admin.button>
                                <form method="post" action="{{ route('admin.brands.destroy', $brand->id) }}" class="d-inline">
                                    @csrf
                                    @method('DELETE')
                                    <x-admin.button type="submit" variant="danger" size="sm">Xóa</x-admin.button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-secondary py-4">Chưa có thương hiệu nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
