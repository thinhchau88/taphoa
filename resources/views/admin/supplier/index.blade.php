<x-layouts.admin title="Nhà cung cấp" :breadcrumbs="[['label' => 'Kho'], ['label' => 'Nhà cung cấp']]">
    <x-slot:actions>
        @if (auth('admin')->user()?->can('purchase.manage'))
            <x-admin.button :href="route('admin.suppliers.create')" variant="primary" icon="ti-plus">Thêm nhà cung cấp</x-admin.button>
        @endif
    </x-slot:actions>

    <x-admin.card>
        <form method="get" action="{{ route('admin.suppliers.index') }}" class="row g-2 mb-3">
            <div class="col-md-4">
                <input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="Tìm theo tên, mã, SĐT...">
            </div>
            <div class="col-auto">
                <x-admin.button type="submit" variant="primary" icon="ti-search">Tìm kiếm</x-admin.button>
            </div>
        </form>

        <x-admin.table>
            <thead>
                <tr>
                    <th>Mã</th>
                    <th>Tên nhà cung cấp</th>
                    <th>Liên hệ</th>
                    <th>Địa chỉ</th>
                    <th>Trạng thái</th>
                    <th class="text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($suppliers as $supplier)
                    <tr>
                        <td><code>{{ $supplier->code }}</code></td>
                        <td class="fw-semibold">{{ $supplier->name }}</td>
                        <td>
                            <div>{{ $supplier->contactName ?? '—' }}</div>
                            <div class="small text-secondary">{{ $supplier->phone }} {{ $supplier->email ? '· '.$supplier->email : '' }}</div>
                        </td>
                        <td class="small">{{ $supplier->address ?? '—' }}</td>
                        <td>
                            <span class="badge {{ $supplier->isActive ? 'bg-green-lt' : 'bg-red-lt' }}">
                                {{ $supplier->isActive ? 'Hoạt động' : 'Ngừng' }}
                            </span>
                        </td>
                        <td class="text-end">
                            @if (auth('admin')->user()?->can('purchase.manage'))
                                <x-admin.button :href="route('admin.suppliers.edit', $supplier->id)" variant="outline" size="sm">Sửa</x-admin.button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">Chưa có nhà cung cấp nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
