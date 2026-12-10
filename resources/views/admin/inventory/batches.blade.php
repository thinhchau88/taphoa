<x-layouts.admin title="Danh sách lô hàng (Batches)" :breadcrumbs="[['label' => 'Tồn kho', 'url' => route('admin.inventory.index')], ['label' => 'Lô hàng']]">
    <x-admin.card>
        @php $unitMap = collect($sellableUnits)->keyBy('variantUnitId'); @endphp
        <x-admin.table>
            <thead>
                <tr>
                    <th>Mã lô</th>
                    <th>Sản phẩm / Đơn vị</th>
                    <th>NSX / HSD</th>
                    <th>Ngày nhập</th>
                    <th>Tồn / Giữ / Khả dụng</th>
                    <th>Giá trị lô</th>
                    <th>Trạng thái</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($balances as $b)
                    @php $u = $unitMap->get($b->productVariantUnitId); @endphp
                    <tr>
                        <td><code>{{ $b->batchCode }}</code></td>
                        <td>
                            @if ($u)
                                <div class="fw-semibold">{{ $u->productName }}</div>
                                <div class="small text-secondary">{{ $u->variantName ?? 'Mặc định' }} · {{ $u->unitName }}</div>
                            @else
                                Unit #{{ $b->productVariantUnitId }}
                            @endif
                        </td>
                        <td class="small">
                            <div>NSX: {{ $b->manufacturedOn ? $b->manufacturedOn->format('d/m/Y') : '—' }}</div>
                            <div>HSD: {{ $b->expiresOn ? $b->expiresOn->format('d/m/Y') : 'Không HSD' }}</div>
                        </td>
                        <td class="small text-secondary">@datetime($b->receivedAt)</td>
                        <td>{{ $b->onHandQuantity }} / {{ $b->reservedQuantity }} / <strong>{{ $b->availableQuantity }}</strong></td>
                        <td>@money($b->totalCost)</td>
                        <td><span class="badge {{ $b->batchStatus->value === 'ACTIVE' ? 'bg-green-lt' : 'bg-red-lt' }}">{{ $b->batchStatus->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-secondary py-4">Chưa có lô hàng nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
