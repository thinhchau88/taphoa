@php
    $isEdit = $discount !== null;
    $title = $isEdit ? 'Sửa giảm giá sản phẩm #'.$discount->id : 'Thêm giảm giá sản phẩm';
    $selectedProductId = (int) old('product_id', $discount?->productId ?? 0);
    $selectedUnitId = old('product_variant_unit_id', $discount?->productVariantUnitId);
    $startsLocal = old('starts_at', $discount?->startsAt ? $time->toDisplay($discount->startsAt)->format('Y-m-d\TH:i') : '');
    $endsLocal = old('ends_at', $discount?->endsAt ? $time->toDisplay($discount->endsAt)->format('Y-m-d\TH:i') : '');
@endphp
<x-layouts.admin :title="$title" :breadcrumbs="[['label' => 'Bán hàng'], ['label' => 'Giảm giá sản phẩm', 'url' => route('admin.product-discounts.index')], ['label' => $isEdit ? 'Cập nhật' : 'Thêm mới']]">
    <x-admin.card :title="$title">
        <p class="text-secondary small mb-3">
            Giảm giá theo sản phẩm áp dụng trên giá bán thực tế của từng nhóm khách hàng và có thể kết hợp với <strong>tối đa 1 mã giảm giá (coupon)</strong> khi thanh toán. Nếu cùng sản phẩm có cả giảm giá toàn sản phẩm và giảm giá riêng cho một đơn vị bán, giảm giá theo đơn vị bán sẽ được ưu tiên.
        </p>

        <form method="post" action="{{ $isEdit ? route('admin.product-discounts.update', $discount->id) : route('admin.product-discounts.store') }}">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label required" for="pd-product">Sản phẩm</label>
                    <select name="product_id" id="pd-product" class="form-select" required>
                        <option value="">— Chọn sản phẩm —</option>
                        @foreach ($productOptions as $opt)
                            <option value="{{ $opt['id'] }}" @selected($selectedProductId === $opt['id'])>{{ $opt['name'] }}</option>
                        @endforeach
                    </select>
                    @error('product_id') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="pd-unit">Đơn vị bán áp dụng (để trống = toàn sản phẩm)</label>
                    <select name="product_variant_unit_id" id="pd-unit" class="form-select">
                        <option value="">— Tất cả đơn vị bán của sản phẩm —</option>
                    </select>
                    @error('product_variant_unit_id') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                </div>

                <div class="col-md-4">
                    <label class="form-label required" for="pd-type">Loại giảm giá</label>
                    <select name="discount_type" id="pd-type" class="form-select" required>
                        @foreach ($discountTypes as $type)
                            <option value="{{ $type->value }}" @selected(old('discount_type', $discount?->discountType->value ?? 'PERCENT') === $type->value)>
                                {{ $type->value === 'PERCENT' ? 'Phần trăm (%)' : 'Số tiền cố định (VNĐ)' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <x-admin.input
                        name="discount_value"
                        type="number"
                        step="0.01"
                        min="0.01"
                        label="Giá trị giảm"
                        :value="old('discount_value', $discount ? rtrim(rtrim($discount->discountValue, '0'), '.') : '')"
                        required
                    />
                </div>

                <div class="col-md-4 d-flex align-items-end pb-3">
                    <x-admin.checkbox name="is_active" label="Kích hoạt ngay" :checked="old('is_active', $discount?->isActive ?? true)" />
                </div>

                <div class="col-md-6">
                    <x-admin.input name="starts_at" type="datetime-local" label="Bắt đầu (giờ Việt Nam, tùy chọn)" :value="$startsLocal" />
                </div>

                <div class="col-md-6">
                    <x-admin.input name="ends_at" type="datetime-local" label="Kết thúc (hiển thị đếm ngược khi có đặt)" :value="$endsLocal" />
                </div>
            </div>

            <div class="d-flex gap-2 mt-3">
                <x-admin.button type="submit" variant="primary">{{ $isEdit ? 'Lưu thay đổi' : 'Tạo giảm giá' }}</x-admin.button>
                <x-admin.button :href="route('admin.product-discounts.index')" variant="secondary">Quay lại</x-admin.button>
            </div>
        </form>
    </x-admin.card>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var options = @json($productOptions);
                var selectedUnit = @json($selectedUnitId !== null && $selectedUnitId !== '' ? (int) $selectedUnitId : null);
                var productSelect = document.getElementById('pd-product');
                var unitSelect = document.getElementById('pd-unit');
                if (!productSelect || !unitSelect) return;

                function syncUnits(keepSelected) {
                    var pid = parseInt(productSelect.value || '0', 10);
                    var found = options.find(function (p) { return p.id === pid; });
                    unitSelect.innerHTML = '<option value="">— Tất cả đơn vị bán của sản phẩm —</option>';
                    if (!found || !Array.isArray(found.units)) return;
                    found.units.forEach(function (u) {
                        var opt = document.createElement('option');
                        opt.value = String(u.id);
                        opt.textContent = u.label;
                        if (keepSelected && selectedUnit === u.id) {
                            opt.selected = true;
                        }
                        unitSelect.appendChild(opt);
                    });
                }

                productSelect.addEventListener('change', function () {
                    selectedUnit = null;
                    syncUnits(false);
                });
                syncUnits(true);
            });
        </script>
    @endpush
</x-layouts.admin>
