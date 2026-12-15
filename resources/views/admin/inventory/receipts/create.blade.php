@php
    $oldItems = old('items');
    if (is_array($oldItems) && count($oldItems) > 0) {
        $initialRows = array_values($oldItems);
    } elseif ($purchaseOrder !== null && count($purchaseOrder->items) > 0) {
        $initialRows = array_map(static fn ($poItem): array => [
            'purchase_order_item_id' => $poItem->id,
            'variant_unit_id' => $poItem->productVariantUnitId,
            'quantity' => $poItem->quantity,
            'unit_cost' => (int) $poItem->unitCost,
            'batch_code' => '',
            'manufactured_on' => '',
            'expires_on' => '',
        ], $purchaseOrder->items);
    } else {
        $initialRows = [[
            'purchase_order_item_id' => null,
            'variant_unit_id' => '',
            'quantity' => 1,
            'unit_cost' => 0,
            'batch_code' => '',
            'manufactured_on' => '',
            'expires_on' => '',
        ]];
    }
@endphp
<x-layouts.admin title="Nhập hàng vào kho" :breadcrumbs="[['label' => 'Kho'], ['label' => 'Nhập hàng', 'url' => route('admin.goods-receipts.index')], ['label' => 'Tạo phiếu']]">
    <x-admin.card>
        <form method="post" action="{{ route('admin.goods-receipts.store') }}" enctype="multipart/form-data" id="goods-receipt-form">
            @csrf
            @if ($purchaseOrder !== null)
                <input type="hidden" name="purchase_order_id" value="{{ $purchaseOrder->id }}">
                <x-admin.alert type="info" :message="'Đang nhập hàng theo Đơn mua hàng '.$purchaseOrder->code.' ('.$purchaseOrder->supplierName.')'" />
            @endif

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="supplier_id">Nhà cung cấp</label>
                    <select name="supplier_id" id="supplier_id" class="form-select @error('supplier_id') is-invalid @enderror">
                        <option value="">— Chọn nhà cung cấp —</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((int) old('supplier_id', $purchaseOrder?->supplierId) === $supplier->id)>
                                {{ $supplier->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('supplier_id')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-4">
                    <x-admin.input name="supplier_invoice_no" label="Số hóa đơn NCC" :value="old('supplier_invoice_no')" placeholder="VD: HD-2026-001" />
                </div>
                <div class="col-md-4">
                    <x-admin.input name="note" label="Ghi chú" :value="old('note')" placeholder="Ghi chú giao nhận, tình trạng hàng..." />
                </div>
            </div>

            <hr class="my-3">

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div>
                    <h4 class="mb-0">Chi tiết hàng nhập (tạo lô mới hoặc nhập vào lô có sẵn)</h4>
                    <div class="form-hint">Có thể thêm nhiều sản phẩm / biến thể / đơn vị bán khác nhau trong cùng một phiếu nhập kho.</div>
                </div>
                <button type="button" class="btn btn-outline-primary btn-sm" id="add-receipt-row-btn">
                    <i class="ti ti-plus me-1"></i>Thêm dòng hàng
                </button>
            </div>

            @error('items')
                <div class="alert alert-danger py-2 small">{{ $message }}</div>
            @enderror

            <div id="receipt-items-container" class="d-grid gap-2">
                @foreach ($initialRows as $idx => $row)
                    <div class="receipt-item-row border rounded p-3 bg-body-tertiary" data-row-index="{{ $idx }}">
                        @if (! empty($row['purchase_order_item_id']))
                            <input type="hidden" name="items[{{ $idx }}][purchase_order_item_id]" value="{{ $row['purchase_order_item_id'] }}">
                        @endif
                        <div class="row g-2 align-items-end">
                            <div class="col-lg-4 col-md-12">
                                <label class="form-label required mb-1">Sản phẩm / Biến thể / Đơn vị</label>
                                <input
                                    type="search"
                                    class="form-control form-control-sm mb-1 js-unit-search"
                                    placeholder="Lọc nhanh theo tên, SKU, đơn vị..."
                                    autocomplete="off"
                                >
                                <select
                                    name="items[{{ $idx }}][variant_unit_id]"
                                    class="form-select js-unit-select @error('items.'.$idx.'.variant_unit_id') is-invalid @enderror"
                                    required
                                >
                                    <option value="">— Chọn sản phẩm / đơn vị —</option>
                                    @foreach ($sellableUnits as $u)
                                        @php
                                            $label = trim($u->productName.($u->variantName ? ' ('.$u->variantName.')' : '').' — '.$u->unitName.' ['.$u->sku.']');
                                        @endphp
                                        <option
                                            value="{{ $u->variantUnitId }}"
                                            data-search="{{ mb_strtolower($label) }}"
                                            @selected((int) ($row['variant_unit_id'] ?? 0) === $u->variantUnitId)
                                        >
                                            {{ $label }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('items.'.$idx.'.variant_unit_id')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-lg-1 col-md-3 col-6">
                                <label class="form-label required mb-1">Số lượng</label>
                                <input
                                    type="number"
                                    name="items[{{ $idx }}][quantity]"
                                    value="{{ $row['quantity'] ?? 1 }}"
                                    min="1"
                                    required
                                    class="form-control js-qty-input @error('items.'.$idx.'.quantity') is-invalid @enderror"
                                >
                            </div>
                            <div class="col-lg-2 col-md-3 col-6">
                                <label class="form-label required mb-1">Giá nhập (VND)</label>
                                <input
                                    type="number"
                                    name="items[{{ $idx }}][unit_cost]"
                                    value="{{ $row['unit_cost'] ?? 0 }}"
                                    min="0"
                                    step="1"
                                    required
                                    class="form-control js-cost-input @error('items.'.$idx.'.unit_cost') is-invalid @enderror"
                                >
                            </div>
                            <div class="col-lg-2 col-md-3 col-6">
                                <label class="form-label mb-1">Mã lô (tùy chọn)</label>
                                <input
                                    type="text"
                                    name="items[{{ $idx }}][batch_code]"
                                    value="{{ $row['batch_code'] ?? '' }}"
                                    placeholder="LOT-..."
                                    maxlength="50"
                                    class="form-control"
                                >
                            </div>
                            <div class="col-lg-1 col-md-3 col-6">
                                <label class="form-label mb-1">NSX</label>
                                <input
                                    type="date"
                                    name="items[{{ $idx }}][manufactured_on]"
                                    value="{{ $row['manufactured_on'] ?? '' }}"
                                    class="form-control"
                                >
                            </div>
                            <div class="col-lg-2 col-md-4 col-12">
                                <div class="d-flex align-items-end gap-2">
                                    <div class="flex-grow-1">
                                        <label class="form-label mb-1">Hạn sử dụng</label>
                                        <input
                                            type="date"
                                            name="items[{{ $idx }}][expires_on]"
                                            value="{{ $row['expires_on'] ?? '' }}"
                                            class="form-control"
                                        >
                                    </div>
                                    <button
                                        type="button"
                                        class="btn btn-icon btn-outline-danger js-remove-row-btn"
                                        title="Xóa dòng này"
                                        @disabled(count($initialRows) <= 1)
                                    >
                                        <i class="ti ti-trash"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex justify-content-end mt-2 small text-secondary">
                            Thành tiền dòng:&nbsp;<strong class="text-dark js-line-total">0 ₫</strong>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="border rounded p-3 mt-3 bg-light d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="d-flex flex-wrap gap-4 small">
                    <span>Số dòng hàng: <strong id="receipt-summary-lines">{{ count($initialRows) }}</strong></span>
                    <span>Tổng số lượng: <strong id="receipt-summary-qty">0</strong></span>
                </div>
                <div class="fs-4">
                    Tổng giá trị nhập: <strong class="text-primary" id="receipt-summary-total">0 ₫</strong>
                </div>
            </div>

            <hr class="my-3">

            <div class="mb-3">
                <label class="form-label fw-semibold" for="receipt-images-input">
                    <i class="ti ti-camera me-1"></i>Ảnh xác nhận nhập kho (tùy chọn, nhiều ảnh)
                </label>
                <div class="form-hint mb-2">
                    Tải lên ảnh phiếu giao hàng, hóa đơn nhà cung cấp hoặc ảnh chụp hàng thực tế. Hỗ trợ JPG, PNG, WebP (tối đa 10 ảnh/lần, mỗi ảnh tối đa 5MB).
                </div>
                <input
                    id="receipt-images-input"
                    type="file"
                    name="images[]"
                    multiple
                    accept="image/jpeg,image/png,image/webp"
                    class="form-control @error('images') is-invalid @enderror @error('images.*') is-invalid @enderror"
                >
                @error('images')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
                @error('images.*')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
                <div id="receipt-images-preview" class="row g-2 mt-2"></div>
            </div>

            <div class="d-flex gap-2 mt-3">
                <x-admin.button type="submit" variant="primary" icon="ti-check">Xác nhận nhập kho</x-admin.button>
                <x-admin.button :href="route('admin.goods-receipts.index')" variant="secondary">Quay lại</x-admin.button>
            </div>
        </form>
    </x-admin.card>

    <template id="receipt-row-template">
        <div class="receipt-item-row border rounded p-3 bg-body-tertiary" data-row-index="__IDX__">
            <div class="row g-2 align-items-end">
                <div class="col-lg-4 col-md-12">
                    <label class="form-label required mb-1">Sản phẩm / Biến thể / Đơn vị</label>
                    <input
                        type="search"
                        class="form-control form-control-sm mb-1 js-unit-search"
                        placeholder="Lọc nhanh theo tên, SKU, đơn vị..."
                        autocomplete="off"
                    >
                    <select name="items[__IDX__][variant_unit_id]" class="form-select js-unit-select" required>
                        <option value="">— Chọn sản phẩm / đơn vị —</option>
                        @foreach ($sellableUnits as $u)
                            @php
                                $label = trim($u->productName.($u->variantName ? ' ('.$u->variantName.')' : '').' — '.$u->unitName.' ['.$u->sku.']');
                            @endphp
                            <option value="{{ $u->variantUnitId }}" data-search="{{ mb_strtolower($label) }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-1 col-md-3 col-6">
                    <label class="form-label required mb-1">Số lượng</label>
                    <input type="number" name="items[__IDX__][quantity]" value="1" min="1" required class="form-control js-qty-input">
                </div>
                <div class="col-lg-2 col-md-3 col-6">
                    <label class="form-label required mb-1">Giá nhập (VND)</label>
                    <input type="number" name="items[__IDX__][unit_cost]" value="0" min="0" step="1" required class="form-control js-cost-input">
                </div>
                <div class="col-lg-2 col-md-3 col-6">
                    <label class="form-label mb-1">Mã lô (tùy chọn)</label>
                    <input type="text" name="items[__IDX__][batch_code]" placeholder="LOT-..." maxlength="50" class="form-control">
                </div>
                <div class="col-lg-1 col-md-3 col-6">
                    <label class="form-label mb-1">NSX</label>
                    <input type="date" name="items[__IDX__][manufactured_on]" class="form-control">
                </div>
                <div class="col-lg-2 col-md-4 col-12">
                    <div class="d-flex align-items-end gap-2">
                        <div class="flex-grow-1">
                            <label class="form-label mb-1">Hạn sử dụng</label>
                            <input type="date" name="items[__IDX__][expires_on]" class="form-control">
                        </div>
                        <button type="button" class="btn btn-icon btn-outline-danger js-remove-row-btn" title="Xóa dòng này">
                            <i class="ti ti-trash"></i>
                        </button>
                    </div>
                </div>
            </div>
            <div class="d-flex justify-content-end mt-2 small text-secondary">
                Thành tiền dòng:&nbsp;<strong class="text-dark js-line-total">0 ₫</strong>
            </div>
        </div>
    </template>

    @push('scripts')
        <script>
            (function () {
                const container = document.getElementById('receipt-items-container');
                const addBtn = document.getElementById('add-receipt-row-btn');
                const rowTemplate = document.getElementById('receipt-row-template');
                const summaryLines = document.getElementById('receipt-summary-lines');
                const summaryQty = document.getElementById('receipt-summary-qty');
                const summaryTotal = document.getElementById('receipt-summary-total');

                let nextIdx = container.querySelectorAll('.receipt-item-row').length;

                function formatVnd(amount) {
                    return new Intl.NumberFormat('vi-VN').format(Math.round(amount)) + ' ₫';
                }

                function updateTotals() {
                    const rows = container.querySelectorAll('.receipt-item-row');
                    let totalQty = 0;
                    let grandTotal = 0;

                    rows.forEach(function (row) {
                        const qty = Math.max(0, parseInt(row.querySelector('.js-qty-input')?.value || '0', 10) || 0);
                        const cost = Math.max(0, parseFloat(row.querySelector('.js-cost-input')?.value || '0') || 0);
                        const lineTotal = qty * cost;
                        totalQty += qty;
                        grandTotal += lineTotal;
                        const lineTotalEl = row.querySelector('.js-line-total');
                        if (lineTotalEl) {
                            lineTotalEl.textContent = formatVnd(lineTotal);
                        }
                        const removeBtn = row.querySelector('.js-remove-row-btn');
                        if (removeBtn) {
                            removeBtn.disabled = rows.length <= 1;
                        }
                    });

                    summaryLines.textContent = String(rows.length);
                    summaryQty.textContent = new Intl.NumberFormat('vi-VN').format(totalQty);
                    summaryTotal.textContent = formatVnd(grandTotal);
                }

                function bindRow(row) {
                    const searchInput = row.querySelector('.js-unit-search');
                    const selectEl = row.querySelector('.js-unit-select');
                    if (searchInput && selectEl) {
                        searchInput.addEventListener('input', function () {
                            const kw = searchInput.value.trim().toLowerCase();
                            Array.from(selectEl.options).forEach(function (opt, idx) {
                                if (idx === 0) {
                                    opt.hidden = false;
                                    return;
                                }
                                const hay = (opt.dataset.search || opt.textContent || '').toLowerCase();
                                opt.hidden = kw !== '' && !hay.includes(kw);
                            });
                        });
                    }

                    row.querySelector('.js-qty-input')?.addEventListener('input', updateTotals);
                    row.querySelector('.js-cost-input')?.addEventListener('input', updateTotals);
                    row.querySelector('.js-remove-row-btn')?.addEventListener('click', function () {
                        if (container.querySelectorAll('.receipt-item-row').length > 1) {
                            row.remove();
                            updateTotals();
                        }
                    });
                }

                container.querySelectorAll('.receipt-item-row').forEach(bindRow);
                updateTotals();

                addBtn?.addEventListener('click', function () {
                    const html = rowTemplate.innerHTML.replaceAll('__IDX__', String(nextIdx++));
                    const wrapper = document.createElement('div');
                    wrapper.innerHTML = html.trim();
                    const newRow = wrapper.firstElementChild;
                    container.appendChild(newRow);
                    bindRow(newRow);
                    updateTotals();
                    newRow.querySelector('.js-unit-search')?.focus();
                });

                // Multi-photo upload preview with per-file removal
                const fileInput = document.getElementById('receipt-images-input');
                const previewGrid = document.getElementById('receipt-images-preview');
                let selectedFiles = new DataTransfer();

                function renderImagePreviews() {
                    if (!previewGrid) return;
                    previewGrid.innerHTML = '';
                    Array.from(selectedFiles.files).forEach(function (file, index) {
                        const col = document.createElement('div');
                        col.className = 'col-6 col-sm-4 col-md-3 col-lg-2';

                        const card = document.createElement('div');
                        card.className = 'border rounded p-1 h-100 d-flex flex-column bg-white position-relative';

                        const img = document.createElement('img');
                        img.className = 'rounded mb-1';
                        img.style.width = '100%';
                        img.style.height = '100px';
                        img.style.objectFit = 'cover';
                        img.alt = file.name;

                        const reader = new FileReader();
                        reader.onload = function (e) {
                            img.src = e.target.result;
                        };
                        reader.readAsDataURL(file);

                        const nameEl = document.createElement('div');
                        nameEl.className = 'small text-truncate text-secondary';
                        nameEl.title = file.name;
                        nameEl.textContent = file.name;

                        const removeBtn = document.createElement('button');
                        removeBtn.type = 'button';
                        removeBtn.className = 'btn btn-sm btn-danger position-absolute top-0 end-0 m-1 px-1 py-0';
                        removeBtn.innerHTML = '&times;';
                        removeBtn.title = 'Bỏ ảnh này';
                        removeBtn.addEventListener('click', function () {
                            const dt = new DataTransfer();
                            Array.from(selectedFiles.files).forEach(function (f, i) {
                                if (i !== index) dt.items.add(f);
                            });
                            selectedFiles = dt;
                            fileInput.files = selectedFiles.files;
                            renderImagePreviews();
                        });

                        card.appendChild(img);
                        card.appendChild(nameEl);
                        card.appendChild(removeBtn);
                        col.appendChild(card);
                        previewGrid.appendChild(col);
                    });
                }

                fileInput?.addEventListener('change', function () {
                    const dt = new DataTransfer();
                    Array.from(selectedFiles.files).forEach(function (f) {
                        dt.items.add(f);
                    });
                    Array.from(fileInput.files || []).forEach(function (f) {
                        if (dt.files.length < 10) {
                            dt.items.add(f);
                        }
                    });
                    selectedFiles = dt;
                    fileInput.files = selectedFiles.files;
                    renderImagePreviews();
                });
            })();
        </script>
    @endpush
</x-layouts.admin>
