<x-layouts.admin title="Cảnh báo tồn kho & Hạn sử dụng" :breadcrumbs="[['label' => 'Tồn kho', 'url' => route('admin.inventory.index')], ['label' => 'Cảnh báo']]">
    @php $unitMap = collect($sellableUnits)->keyBy('variantUnitId'); @endphp
    <div class="row row-cards">
        <div class="col-md-6">
            <x-admin.card title="Hàng sắp hết (≤ 10)">
                <x-admin.table>
                    <thead>
                        <tr>
                            <th>Sản phẩm / Đơn vị</th>
                            <th>Khả dụng</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($lowStocks as $s)
                            @php $u = $unitMap->get($s->productVariantUnitId); @endphp
                            <tr>
                                <td>{{ $u ? $u->productName.' ('.$u->unitName.')' : 'Unit #'.$s->productVariantUnitId }}</td>
                                <td class="fw-bold text-danger">{{ $s->availableQuantity }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="text-center text-secondary py-3">Không có cảnh báo tồn thấp.</td></tr>
                        @endforelse
                    </tbody>
                </x-admin.table>
            </x-admin.card>
        </div>

        <div class="col-md-6">
            <x-admin.card title="Lô hết hạn & Cận hạn (30 ngày)">
                <x-admin.table>
                    <thead>
                        <tr>
                            <th>Mã lô</th>
                            <th>Sản phẩm / Đơn vị</th>
                            <th>Hạn sử dụng</th>
                            <th>Tồn</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($expiryAlerts['expired'] as $b)
                            @php $u = $unitMap->get($b->productVariantUnitId); @endphp
                            <tr class="table-danger">
                                <td><code>{{ $b->batchCode }}</code> <span class="badge bg-red-lt">Hết hạn</span></td>
                                <td>{{ $u ? $u->productName.' ('.$u->unitName.')' : 'Unit #'.$b->productVariantUnitId }}</td>
                                <td>{{ $b->expiresOn?->format('d/m/Y') }}</td>
                                <td>{{ $b->onHandQuantity }}</td>
                            </tr>
                        @endforeach
                        @foreach ($expiryAlerts['near_expiry'] as $b)
                            @php $u = $unitMap->get($b->productVariantUnitId); @endphp
                            <tr class="table-warning">
                                <td><code>{{ $b->batchCode }}</code> <span class="badge bg-yellow-lt">Cận hạn</span></td>
                                <td>{{ $u ? $u->productName.' ('.$u->unitName.')' : 'Unit #'.$b->productVariantUnitId }}</td>
                                <td>{{ $b->expiresOn?->format('d/m/Y') }}</td>
                                <td>{{ $b->onHandQuantity }}</td>
                            </tr>
                        @endforeach
                        @if ($expiryAlerts['expired'] === [] && $expiryAlerts['near_expiry'] === [])
                            <tr><td colspan="4" class="text-center text-secondary py-3">Không có lô hết hạn hoặc cận hạn.</td></tr>
                        @endif
                    </tbody>
                </x-admin.table>
            </x-admin.card>
        </div>
    </div>
</x-layouts.admin>
