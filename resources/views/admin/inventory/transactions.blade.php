<x-layouts.admin title="Lịch sử giao dịch kho" :breadcrumbs="[['label' => 'Tồn kho', 'url' => route('admin.inventory.index')], ['label' => 'Lịch sử kho']]">
    <x-admin.card>
        @php $unitMap = collect($sellableUnits)->keyBy('variantUnitId'); @endphp
        <x-admin.table>
            <thead>
                <tr>
                    <th>Thời gian</th>
                    <th>Loại</th>
                    <th>Sản phẩm / Đơn vị</th>
                    <th>Thay đổi tồn</th>
                    <th>Thay đổi giữ</th>
                    <th>Giá trị</th>
                    <th>Chứng từ / Lý do</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($transactions as $tx)
                    @php $u = $unitMap->get($tx->productVariantUnitId); @endphp
                    <tr>
                        <td class="small text-secondary">@datetime($tx->occurredAt)</td>
                        <td><span class="badge bg-azure-lt">{{ $tx->type->label() }}</span></td>
                        <td>
                            @if ($u)
                                {{ $u->productName }} ({{ $u->unitName }})
                            @else
                                Unit #{{ $tx->productVariantUnitId }}
                            @endif
                        </td>
                        <td class="fw-semibold">{{ $tx->onHandChange > 0 ? '+'.$tx->onHandChange : $tx->onHandChange }}</td>
                        <td>{{ $tx->reservedChange > 0 ? '+'.$tx->reservedChange : $tx->reservedChange }}</td>
                        <td>@money($tx->costChange)</td>
                        <td class="small">
                            <code>{{ $tx->sourceType }} #{{ $tx->sourceId }}</code>
                            @if ($tx->reason)
                                <div class="text-secondary">{{ $tx->reason }}</div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-secondary py-4">Chưa có giao dịch kho nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
