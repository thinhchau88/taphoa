<x-layouts.admin title="Đơn mua hàng (PO)" :breadcrumbs="[['label' => 'Kho'], ['label' => 'Đơn mua hàng']]">
    <x-slot:actions>
        @if (auth('admin')->user()?->can('purchase.manage'))
            <x-admin.button :href="route('admin.purchase-orders.create')" variant="primary" icon="ti-plus">Tạo đơn mua hàng</x-admin.button>
        @endif
    </x-slot:actions>

    <x-admin.card>
        <x-admin.table>
            <thead>
                <tr>
                    <th>Mã PO</th>
                    <th>Nhà cung cấp</th>
                    <th>Ngày đặt</th>
                    <th>Tổng tiền</th>
                    <th>Trạng thái</th>
                    <th class="text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($purchaseOrders as $po)
                    <tr>
                        <td><code>{{ $po->code }}</code></td>
                        <td class="fw-semibold">{{ $po->supplierName }}</td>
                        <td class="small text-secondary">@date($po->orderDate)</td>
                        <td class="fw-bold">@money($po->totalAmount)</td>
                        <td><span class="badge bg-azure-lt">{{ $po->status->label() }}</span></td>
                        <td class="text-end">
                            <x-admin.button :href="route('admin.purchase-orders.show', $po->id)" variant="outline" size="sm">Chi tiết</x-admin.button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">Chưa có đơn mua hàng nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
