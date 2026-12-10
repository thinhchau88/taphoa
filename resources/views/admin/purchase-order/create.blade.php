<x-layouts.admin title="Tạo đơn mua hàng" :breadcrumbs="[['label' => 'Đơn mua hàng', 'url' => route('admin.purchase-orders.index')], ['label' => 'Tạo mới']]">
    <x-admin.card>
        <form method="post" action="{{ route('admin.purchase-orders.store') }}">
            @csrf
            <div class="row">
                <div class="col-md-4">
                    <div class="mb-3">
                        <label class="form-label required" for="supplier_id">Nhà cung cấp</label>
                        <select name="supplier_id" id="supplier_id" class="form-select" required>
                            @foreach ($suppliers as $supplier)
                                <option value="{{ $supplier->id }}">{{ $supplier->name }} ({{ $supplier->code }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="col-md-4">
                    <x-admin.input name="expected_date" type="date" label="Ngày dự kiến giao" />
                </div>
                <div class="col-md-4">
                    <x-admin.input name="note" label="Ghi chú" />
                </div>
            </div>

            <h4 class="mt-3 mb-2">Danh sách hàng đặt</h4>
            <div class="row g-2 align-items-end mb-3">
                <div class="col-md-6">
                    <label class="form-label required">Sản phẩm / Đơn vị</label>
                    <select name="items[0][variant_unit_id]" class="form-select" required>
                        @foreach ($sellableUnits as $u)
                            <option value="{{ $u->variantUnitId }}">
                                {{ $u->productName }} {{ $u->variantName ? '('.$u->variantName.')' : '' }} — {{ $u->unitName }} [{{ $u->sku }}]
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <x-admin.input name="items[0][quantity]" type="number" label="Số lượng" value="1" min="1" required />
                </div>
                <div class="col-md-3">
                    <x-admin.input name="items[0][unit_cost]" type="number" label="Đơn giá nhập (VND)" min="0" required />
                </div>
            </div>

            <div class="d-flex gap-2">
                <x-admin.button type="submit" variant="primary">Đặt hàng</x-admin.button>
                <x-admin.button :href="route('admin.purchase-orders.index')" variant="secondary">Quay lại</x-admin.button>
            </div>
        </form>
    </x-admin.card>
</x-layouts.admin>
