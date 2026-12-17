@php
    $admin = auth('admin')->user();
    $canViewInventory = $admin?->can('inventory.view') ?? false;
    $canViewOrders = $admin?->can('order.view') ?? false;
    $canConvertStock = $admin?->can('inventory.convert') ?? false;
    $hasFilters = ($filters['q'] ?? '') !== '' || ($filters['date_from'] ?? '') !== '' || ($filters['date_to'] ?? '') !== '' || $selectedUnitId !== null;
@endphp
<x-layouts.admin title="Lịch sử giao dịch kho" :breadcrumbs="[['label' => 'Tồn kho', 'url' => route('admin.inventory.index')], ['label' => 'Lịch sử kho']]">
    <x-admin.card>
        <form method="get" action="{{ route('admin.inventory.transactions') }}" class="row g-2 align-items-end mb-3">
            @if ($selectedUnitId !== null)
                <input type="hidden" name="variant_unit_id" value="{{ $selectedUnitId }}">
            @endif
            <div class="col-md-4">
                <label class="form-label small mb-1" for="tx-filter-q">Tên sản phẩm / SKU</label>
                <input
                    id="tx-filter-q"
                    type="search"
                    name="q"
                    value="{{ $filters['q'] ?? '' }}"
                    class="form-control"
                    placeholder="Tìm tên sản phẩm hoặc mã SKU..."
                >
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1" for="tx-filter-from">Từ ngày</label>
                <input
                    id="tx-filter-from"
                    type="date"
                    name="date_from"
                    value="{{ $filters['date_from'] ?? '' }}"
                    class="form-control"
                >
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1" for="tx-filter-to">Đến ngày</label>
                <input
                    id="tx-filter-to"
                    type="date"
                    name="date_to"
                    value="{{ $filters['date_to'] ?? '' }}"
                    class="form-control"
                >
            </div>
            <div class="col-md-2 d-flex gap-2">
                <x-admin.button type="submit" variant="primary" icon="ti-search" class="flex-grow-1">Lọc</x-admin.button>
                @if ($hasFilters)
                    <a href="{{ route('admin.inventory.transactions') }}" class="btn btn-outline-secondary" title="Xóa bộ lọc">
                        <i class="ti ti-x"></i>
                    </a>
                @endif
            </div>
        </form>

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
                    @php
                        $u = $unitMap->get($tx->productVariantUnitId);
                        $refUrl = null;
                        $refLabel = $tx->sourceType.' #'.$tx->sourceId;

                        if ($tx->sourceType === 'GOODS_RECEIPT' && $canViewInventory && Route::has('admin.goods-receipts.show')) {
                            $refUrl = route('admin.goods-receipts.show', $tx->sourceId);
                        } elseif ($tx->sourceType === 'ORDER' && $canViewOrders && Route::has('admin.orders.show')) {
                            $refUrl = route('admin.orders.show', $tx->sourceId);
                        } elseif ($tx->sourceType === 'STOCK_CONVERSION' && $canConvertStock && Route::has('admin.stock-conversions.show')) {
                            $refUrl = route('admin.stock-conversions.show', $tx->sourceId);
                        } elseif ($tx->sourceType === 'STOCK_ADJUSTMENT' && $canViewInventory && Route::has('admin.stock-adjustments.index')) {
                            $refUrl = route('admin.stock-adjustments.index');
                        }
                    @endphp
                    <tr>
                        <td class="small text-secondary">@datetime($tx->occurredAt)</td>
                        <td><span class="badge bg-azure-lt">{{ $tx->type->label() }}</span></td>
                        <td>
                            @if ($u)
                                <div class="fw-semibold">{{ $u->productName }}</div>
                                <div class="small text-secondary">{{ $u->variantName ? $u->variantName.' · ' : '' }}{{ $u->unitName }} (<code>{{ $u->sku }}</code>)</div>
                            @else
                                Unit #{{ $tx->productVariantUnitId }}
                            @endif
                        </td>
                        <td class="fw-semibold {{ $tx->onHandChange > 0 ? 'text-success' : ($tx->onHandChange < 0 ? 'text-danger' : '') }}">
                            {{ $tx->onHandChange > 0 ? '+'.$tx->onHandChange : $tx->onHandChange }}
                        </td>
                        <td>{{ $tx->reservedChange > 0 ? '+'.$tx->reservedChange : $tx->reservedChange }}</td>
                        <td>@money($tx->costChange)</td>
                        <td class="small">
                            @if ($refUrl !== null)
                                <a href="{{ $refUrl }}" class="text-decoration-none fw-semibold" title="Xem chi tiết chứng từ">
                                    <code>{{ $refLabel }}</code> <i class="ti ti-external-link"></i>
                                </a>
                            @else
                                <code>{{ $refLabel }}</code>
                            @endif
                            @if ($tx->reason)
                                <div class="text-secondary">{{ $tx->reason }}</div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-secondary py-4">Không tìm thấy giao dịch kho phù hợp.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
