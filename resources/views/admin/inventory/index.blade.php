<x-layouts.admin title="Tổng quan tồn kho" :breadcrumbs="[['label' => 'Kho'], ['label' => 'Tồn kho']]">
    <x-slot:actions>
        <x-admin.button :href="route('admin.inventory.batches')" variant="outline" icon="ti-layers-subtract">Lô hàng (FEFO)</x-admin.button>
        <x-admin.button :href="route('admin.inventory.transactions')" variant="outline" icon="ti-history">Lịch sử kho</x-admin.button>
        <x-admin.button :href="route('admin.inventory.alerts')" variant="outline" icon="ti-alert-triangle">Cảnh báo</x-admin.button>
        @if (auth('admin')->user()?->can('inventory.receipt.create'))
            <x-admin.button :href="route('admin.goods-receipts.create')" variant="primary" icon="ti-truck-delivery">Nhập kho</x-admin.button>
        @endif
    </x-slot:actions>

    <x-admin.card>
        @php $unitMap = collect($sellableUnits)->keyBy('variantUnitId'); @endphp
        <x-admin.table>
            <thead>
                <tr>
                    <th>Sản phẩm / Biến thể / Đơn vị</th>
                    <th>Tồn thực tế</th>
                    <th>Đang giữ</th>
                    <th>Khả dụng</th>
                    <th>Tổng giá trị</th>
                    <th>Giá vốn TB</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($stocks as $stock)
                    @php $u = $unitMap->get($stock->productVariantUnitId); @endphp
                    <tr>
                        <td>
                            @if ($u)
                                <div class="fw-semibold">{{ $u->productName }}</div>
                                <div class="small text-secondary">{{ $u->variantName ?? 'Mặc định' }} · {{ $u->unitName }} (<code>{{ $u->sku }}</code>)</div>
                            @else
                                Unit #{{ $stock->productVariantUnitId }}
                            @endif
                        </td>
                        <td>{{ $stock->onHandQuantity }}</td>
                        <td>{{ $stock->reservedQuantity }}</td>
                        <td class="fw-bold">{{ $stock->availableQuantity }}</td>
                        <td>@money($stock->totalCost)</td>
                        <td class="small text-secondary">
                            {{ $stock->averageUnitCost !== null ? number_format((float) $stock->averageUnitCost, 0, ',', '.').' ₫' : '—' }}
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">Chưa có dữ liệu tồn kho.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
