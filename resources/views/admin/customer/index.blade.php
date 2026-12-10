<x-layouts.admin title="Khách hàng" :breadcrumbs="[['label' => 'Bán hàng'], ['label' => 'Khách hàng']]">
    <x-admin.card>
        <form method="get" action="{{ route('admin.customers.index') }}" class="row g-2 mb-3">
            <div class="col-md-4">
                <input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="Tìm theo tên, SĐT, email, mã KH...">
            </div>
            <div class="col-auto">
                <x-admin.button type="submit" variant="primary" icon="ti-search">Tìm kiếm</x-admin.button>
            </div>
        </form>

        <x-admin.table>
            <thead>
                <tr>
                    <th>Mã KH</th>
                    <th>Họ tên</th>
                    <th>Điện thoại / Email</th>
                    <th>Nhóm</th>
                    <th>Trạng thái</th>
                    <th class="text-end">Chi tiết</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($customers as $customer)
                    <tr>
                        <td><code>{{ $customer->code }}</code></td>
                        <td class="fw-semibold">{{ $customer->name }}</td>
                        <td>
                            <div>{{ $customer->phone ?? '—' }}</div>
                            @if ($customer->email)
                                <div class="text-secondary small">{{ $customer->email }}</div>
                            @endif
                        </td>
                        <td><span class="badge bg-teal-lt">{{ $customer->customerGroupName }}</span></td>
                        <td>
                            <span class="badge {{ $customer->status->value === 'ACTIVE' ? 'bg-green-lt' : 'bg-red-lt' }}">
                                {{ $customer->status->label() }}
                            </span>
                        </td>
                        <td class="text-end">
                            <x-admin.button :href="route('admin.customers.show', $customer->id)" variant="outline" size="sm">Xem</x-admin.button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center text-secondary py-4">Chưa có khách hàng nào.</td>
                    </tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
