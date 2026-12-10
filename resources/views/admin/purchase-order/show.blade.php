<x-layouts.admin :title="'Đơn mua hàng: '.$purchaseOrder->code" :breadcrumbs="[['label' => 'Đơn mua hàng', 'url' => route('admin.purchase-orders.index')], ['label' => $purchaseOrder->code]]">
    <x-slot:actions>
        @if (in_array($purchaseOrder->status->value, ['ORDERED', 'PARTIALLY_RECEIVED'], true) && auth('admin')->user()?->can('inventory.receipt.create'))
            <x-admin.button :href="route('admin.goods-receipts.create', ['purchase_order_id' => $purchaseOrder->id])" variant="primary" icon="ti-truck-delivery">Nhận hàng vào kho</x-admin.button>
        @endif
    </x-slot:actions>

    <div class="row row-cards">
        <div class="col-md-4">
            <x-admin.card title="Thông tin đơn">
                <dl class="row mb-0">
                    <dt class="col-5 text-secondary">Mã PO</dt>
                    <dd class="col-7"><code>{{ $purchaseOrder->code }}</code></dd>
                    <dt class="col-5 text-secondary">Nhà cung cấp</dt>
                    <dd class="col-7 fw-semibold">{{ $purchaseOrder->supplierName }}</dd>
                    <dt class="col-5 text-secondary">Trạng thái</dt>
                    <dd class="col-7"><span class="badge bg-azure-lt">{{ $purchaseOrder->status->label() }}</span></dd>
                    <dt class="col-5 text-secondary">Tổng tiền</dt>
                    <dd class="col-7 fw-bold">@money($purchaseOrder->totalAmount)</dd>
                </dl>

                @if (in_array($purchaseOrder->status->value, ['DRAFT', 'ORDERED'], true) && auth('admin')->user()?->can('purchase.manage'))
                    <hr>
                    <form method="post" action="{{ route('admin.purchase-orders.cancel', $purchaseOrder->id) }}">
                        @csrf
                        <x-admin.input name="reason" label="Lý do hủy" required />
                        <x-admin.button type="submit" variant="danger" size="sm">Hủy đơn mua hàng</x-admin.button>
                    </form>
                @endif
            </x-admin.card>
        </div>

        <div class="col-md-8">
            <x-admin.card title="Chi tiết mặt hàng">
                @php $unitMap = collect($sellableUnits)->keyBy('variantUnitId'); @endphp
                <x-admin.table>
                    <thead>
                        <tr>
                            <th>Sản phẩm / Đơn vị</th>
                            <th>Đặt mua</th>
                            <th>Đã nhận (basis)</th>
                            <th>Đơn giá</th>
                            <th>Thành tiền</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($purchaseOrder->items as $item)
                            @php $u = $unitMap->get($item->productVariantUnitId); @endphp
                            <tr>
                                <td>
                                    @if ($u)
                                        <div class="fw-semibold">{{ $u->productName }}</div>
                                        <div class="small text-secondary">{{ $u->variantName ?? 'Mặc định' }} · {{ $item->unitName }}</div>
                                    @else
                                        Unit #{{ $item->productVariantUnitId }}
                                    @endif
                                </td>
                                <td>{{ $item->quantity }} {{ $item->unitName }}</td>
                                <td>{{ $item->receivedBasisQuantity }} / {{ $item->basisQuantity }}</td>
                                <td>{{ number_format((float) $item->unitCost, 0, ',', '.') }} ₫</td>
                                <td class="fw-bold">@money($item->lineTotal)</td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-admin.table>
            </x-admin.card>
        </div>
    </div>
</x-layouts.admin>
