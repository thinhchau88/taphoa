<x-layouts.admin title="Phiếu nhập kho" :breadcrumbs="[['label' => 'Kho'], ['label' => 'Nhập hàng']]">
    <x-slot:actions>
        @if (auth('admin')->user()?->can('inventory.receipt.create'))
            <x-admin.button :href="route('admin.goods-receipts.create')" variant="primary" icon="ti-plus">Tạo phiếu nhập kho</x-admin.button>
        @endif
    </x-slot:actions>

    <x-admin.card>
        @php $supplierMap = collect($suppliers)->keyBy('id'); @endphp
        <x-admin.table>
            <thead>
                <tr>
                    <th>Mã phiếu</th>
                    <th>Nhà cung cấp</th>
                    <th>Ngày nhập</th>
                    <th>Tổng tiền</th>
                    <th>Trạng thái</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($receipts as $r)
                    <tr>
                        <td><code>{{ $r->code }}</code></td>
                        <td>{{ $r->supplierId ? ($supplierMap->get($r->supplierId)?->name ?? 'NCC #'.$r->supplierId) : '—' }}</td>
                        <td class="small text-secondary">@datetime($r->receivedAt)</td>
                        <td class="fw-bold">@money($r->totalAmount)</td>
                        <td><span class="badge bg-green-lt">{{ $r->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-secondary py-4">Chưa có phiếu nhập kho nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
