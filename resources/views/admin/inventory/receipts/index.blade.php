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
                    <th>Người nhập</th>
                    <th class="text-center">Số mặt hàng</th>
                    <th class="text-center">Ảnh xác nhận</th>
                    <th>Ngày nhập</th>
                    <th class="text-end">Tổng tiền</th>
                    <th>Trạng thái</th>
                    <th class="text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($receipts as $r)
                    <tr>
                        <td>
                            <a href="{{ route('admin.goods-receipts.show', $r->id) }}" class="fw-semibold text-decoration-none">
                                <code>{{ $r->code }}</code>
                            </a>
                        </td>
                        <td>{{ $r->supplierId ? ($supplierMap->get($r->supplierId)?->name ?? 'NCC #'.$r->supplierId) : '—' }}</td>
                        <td>{{ $r->createdByAdminName ?? ($r->createdByAdminId ? 'Admin #'.$r->createdByAdminId : '—') }}</td>
                        <td class="text-center">
                            <span class="badge bg-azure-lt">{{ $r->itemCount }} dòng</span>
                        </td>
                        <td class="text-center">
                            @if ($r->imageCount > 0)
                                <span class="badge bg-teal-lt">
                                    <i class="ti ti-photo me-1"></i>{{ $r->imageCount }}
                                </span>
                            @else
                                <span class="text-secondary small">0</span>
                            @endif
                        </td>
                        <td class="small text-secondary">@datetime($r->receivedAt)</td>
                        <td class="text-end fw-bold">@money($r->totalAmount)</td>
                        <td><span class="badge bg-green-lt">{{ $r->status->label() }}</span></td>
                        <td class="text-end text-nowrap">
                            <x-admin.button :href="route('admin.goods-receipts.show', $r->id)" variant="outline" size="sm" icon="ti-eye">Chi tiết</x-admin.button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-secondary py-4">Chưa có phiếu nhập kho nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
