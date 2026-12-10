<x-layouts.admin title="Nhập hàng vào kho" :breadcrumbs="[['label' => 'Nhập hàng', 'url' => route('admin.goods-receipts.index')], ['label' => 'Tạo phiếu']]">
    <x-admin.card>
        <form method="post" action="{{ route('admin.goods-receipts.store') }}">
            @csrf
            @if ($purchaseOrder !== null)
                <input type="hidden" name="purchase_order_id" value="{{ $purchaseOrder->id }}">
                <x-admin.alert type="info" :message="'Đang nhập hàng theo Đơn mua hàng '.$purchaseOrder->code.' ('.$purchaseOrder->supplierName.')'" />
            @endif

            <div class="row">
                <div class="col-md-4">
                    <div class="mb-3">
                        <label class="form-label" for="supplier_id">Nhà cung cấp</label>
                        <select name="supplier_id" id="supplier_id" class="form-select">
                            <option value="">— Chọn nhà cung cấp —</option>
                            @foreach ($suppliers as $supplier)
                                <option value="{{ $supplier->id }}" @selected($purchaseOrder?->supplierId === $supplier->id)>
                                    {{ $supplier->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="col-md-4">
                    <x-admin.input name="supplier_invoice_no" label="Số hóa đơn NCC" />
                </div>
                <div class="col-md-4">
                    <x-admin.input name="note" label="Ghi chú" />
                </div>
            </div>

            <h4 class="mt-3 mb-2">Chi tiết hàng nhập (tạo lô mới hoặc nhập vào lô có sẵn)</h4>

            @php
                $prefillLines = $purchaseOrder !== null ? $purchaseOrder->items : [null];
            @endphp

            @foreach ($prefillLines as $idx => $poItem)
                <div class="row g-2 align-items-end border rounded p-2 mb-2">
                    @if ($poItem !== null)
                        <input type="hidden" name="items[{{ $idx }}][purchase_order_item_id]" value="{{ $poItem->id }}">
                    @endif
                    <div class="col-md-4">
                        <label class="form-label required">Sản phẩm / Đơn vị</label>
                        <select name="items[{{ $idx }}][variant_unit_id]" class="form-select" required>
                            @foreach ($sellableUnits as $u)
                                <option value="{{ $u->variantUnitId }}" @selected($poItem?->productVariantUnitId === $u->variantUnitId)>
                                    {{ $u->productName }} {{ $u->variantName ? '('.$u->variantName.')' : '' }} — {{ $u->unitName }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <x-admin.input name="items[{{ $idx }}][quantity]" type="number" label="Số lượng" :value="$poItem?->quantity ?? 1" min="1" required />
                    </div>
                    <div class="col-md-2">
                        <x-admin.input name="items[{{ $idx }}][unit_cost]" type="number" label="Giá nhập (VND)" :value="$poItem ? (int) $poItem->unitCost : 0" min="0" required />
                    </div>
                    <div class="col-md-2">
                        <x-admin.input name="items[{{ $idx }}][batch_code]" label="Mã lô (tùy chọn)" placeholder="LOT-..." />
                    </div>
                    <div class="col-md-2">
                        <x-admin.input name="items[{{ $idx }}][expires_on]" type="date" label="Hạn sử dụng" />
                    </div>
                </div>
            @endforeach

            <div class="d-flex gap-2 mt-3">
                <x-admin.button type="submit" variant="primary">Xác nhận nhập kho</x-admin.button>
                <x-admin.button :href="route('admin.goods-receipts.index')" variant="secondary">Quay lại</x-admin.button>
            </div>
        </form>
    </x-admin.card>
</x-layouts.admin>
