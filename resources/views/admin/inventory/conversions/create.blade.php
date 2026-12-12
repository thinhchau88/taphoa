<x-layouts.admin title="Tạo phiếu chuyển đổi đơn vị" :breadcrumbs="[
    ['label' => 'Kho hàng', 'url' => route('admin.inventory.index')],
    ['label' => 'Chuyển đổi đơn vị', 'url' => route('admin.stock-conversions.index')],
    ['label' => 'Tạo mới'],
]">
    <x-admin.card title="Chuyển đổi đơn vị tồn kho (Tách / Gộp trong cùng một lô)">
        <p class="text-secondary small mb-3">
            Hệ thống bảo toàn tuyệt đối tổng số lượng cơ sở và tổng giá vốn đến từng đồng. Chỉ chuyển đổi phần tồn kho <strong>khả dụng</strong> (không tính hàng đã giữ cho đơn đặt) trong cùng một lô đang hoạt động (đề xuất lô theo thứ tự <strong>FEFO</strong> — hết hạn sớm nhất trước).
        </p>

        @if ($variants === [])
            <x-admin.alert type="info" title="Chưa có sản phẩm nào cấu hình từ 2 đơn vị trở lên">
                Vui lòng mở trang chỉnh sửa sản phẩm và thêm ít nhất 2 đơn vị đóng gói (ví dụ: <strong>Chai</strong> hệ số 1 và <strong>Thùng 24</strong> hệ số 24) trước khi chuyển đổi tồn kho.
            </x-admin.alert>
            <x-admin.button :href="route('admin.products.index')" variant="primary">Đi tới danh sách sản phẩm</x-admin.button>
        @else
            <form method="post" action="{{ route('admin.stock-conversions.store') }}" id="stock-conversion-form">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label required" for="conv-variant">Sản phẩm / Biến thể</label>
                        <select id="conv-variant" class="form-select" required>
                            <option value="">— Chọn sản phẩm cần tách/gộp —</option>
                            @foreach ($variants as $v)
                                <option value="{{ $v['variant_id'] }}">
                                    {{ $v['product_name'] }}@if ($v['variant_name']) — {{ $v['variant_name'] }}@endif ({{ $v['sku'] }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label required" for="conv-source-unit">Đơn vị nguồn (xuất ra)</label>
                        <select id="conv-source-unit" name="source_variant_unit_id" class="form-select" required disabled>
                            <option value="">— Chọn đơn vị nguồn —</option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label required" for="conv-target-unit">Đơn vị đích (nhập vào)</label>
                        <select id="conv-target-unit" name="target_variant_unit_id" class="form-select" required disabled>
                            <option value="">— Chọn đơn vị đích —</option>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label required" for="conv-batch">Lô hàng (Đề xuất FEFO)</label>
                        <select id="conv-batch" name="batch_id" class="form-select" required disabled>
                            <option value="">— Chọn đơn vị nguồn để tải danh sách lô —</option>
                        </select>
                        <div class="form-hint" id="conv-batch-hint">Lô có hạn sử dụng gần nhất sẽ được tự động chọn ưu tiên.</div>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label required" for="conv-source-qty">Số lượng nguồn cần chuyển</label>
                        <input
                            type="number"
                            id="conv-source-qty"
                            name="source_quantity"
                            value="{{ old('source_quantity', 1) }}"
                            min="1"
                            step="1"
                            class="form-control"
                            required
                        >
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Kết quả quy đổi dự kiến</label>
                        <div id="conv-preview-box" class="border rounded p-2 bg-light small">
                            <span class="text-secondary">Chọn đủ thông tin để xem kết quả quy đổi.</span>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <x-admin.input
                            name="reason"
                            label="Lý do chuyển đổi"
                            placeholder="VD: Mở thùng bán lẻ trên kệ / Đáp ứng đơn hàng"
                            required
                        />
                    </div>

                    <div class="col-md-6">
                        <x-admin.input
                            name="note"
                            label="Ghi chú thêm (tuỳ chọn)"
                            placeholder="Ghi chú nội bộ..."
                        />
                    </div>
                </div>

                <div class="d-flex gap-2 mt-4">
                    <x-admin.button type="submit" variant="primary" id="conv-submit-btn">Xác nhận chuyển đổi kho</x-admin.button>
                    <x-admin.button :href="route('admin.stock-conversions.index')" variant="secondary">Quay lại</x-admin.button>
                </div>
            </form>
        @endif
    </x-admin.card>

    @if ($variants !== [])
        @push('scripts')
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    var variantsData = @json($variants);
                    var optionsUrl = @json(route('admin.stock-conversions.options'));

                    var variantSelect = document.getElementById('conv-variant');
                    var sourceSelect = document.getElementById('conv-source-unit');
                    var targetSelect = document.getElementById('conv-target-unit');
                    var batchSelect = document.getElementById('conv-batch');
                    var qtyInput = document.getElementById('conv-source-qty');
                    var previewBox = document.getElementById('conv-preview-box');
                    var submitBtn = document.getElementById('conv-submit-btn');

                    var currentUnits = [];
                    var currentBatches = [];

                    function formatVnd(amount) {
                        return Math.round(amount).toLocaleString('vi-VN') + ' ₫';
                    }

                    function findUnit(id) {
                        var num = parseInt(id, 10);
                        return currentUnits.find(function (u) { return u.id === num; }) || null;
                    }

                    function findBatch(id) {
                        var num = parseInt(id, 10);
                        return currentBatches.find(function (b) { return b.batch_id === num; }) || null;
                    }

                    function updatePreview() {
                        var src = findUnit(sourceSelect.value);
                        var tgt = findUnit(targetSelect.value);
                        var batch = findBatch(batchSelect.value);
                        var qty = parseInt(qtyInput.value, 10);

                        if (!src || !tgt || isNaN(qty) || qty < 1) {
                            previewBox.innerHTML = '<span class="text-secondary">Chọn đủ đơn vị &amp; số lượng.</span>';
                            submitBtn.disabled = false;
                            return;
                        }

                        if (src.id === tgt.id) {
                            previewBox.innerHTML = '<span class="text-danger">Đơn vị nguồn và đích phải khác nhau.</span>';
                            submitBtn.disabled = true;
                            return;
                        }

                        var basis = qty * src.factor;
                        if (basis % tgt.factor !== 0) {
                            previewBox.innerHTML = '<span class="text-danger fw-semibold">Không chia hết nguyên: ' + qty + ' ' + src.name + ' (' + basis + ' đv cơ sở) không chia hết cho hệ số ' + tgt.factor + '.</span>';
                            submitBtn.disabled = true;
                            return;
                        }

                        var targetQty = basis / tgt.factor;
                        var html = '<div class="fw-semibold text-teal">' + qty + ' ' + src.name + ' &rarr; ' + targetQty + ' ' + tgt.name + '</div>';
                        html += '<div class="text-secondary">Bảo toàn: ' + basis + ' đv cơ sở</div>';

                        if (batch) {
                            if (qty > batch.available_quantity) {
                                html += '<div class="text-danger fw-semibold">Vượt tồn khả dụng lô (' + batch.available_quantity + ').</div>';
                                submitBtn.disabled = true;
                            } else {
                                var totalCost = parseFloat(batch.total_cost);
                                var costMoved = qty === batch.on_hand_quantity
                                    ? totalCost
                                    : Math.round(totalCost * qty / batch.on_hand_quantity);
                                html += '<div class="text-secondary">Giá vốn chuyển dự kiến: <strong>' + formatVnd(costMoved) + '</strong></div>';
                                submitBtn.disabled = false;
                            }
                        } else {
                            submitBtn.disabled = false;
                        }

                        previewBox.innerHTML = html;
                    }

                    function populateTargetUnits() {
                        var srcId = parseInt(sourceSelect.value, 10);
                        targetSelect.innerHTML = '<option value="">— Chọn đơn vị đích —</option>';
                        var activeTargets = currentUnits.filter(function (u) {
                            return u.is_active && u.id !== srcId;
                        });
                        activeTargets.forEach(function (u) {
                            var opt = document.createElement('option');
                            opt.value = u.id;
                            opt.textContent = u.name + ' (x' + u.factor + ')';
                            targetSelect.appendChild(opt);
                        });
                        targetSelect.disabled = activeTargets.length === 0;
                        if (activeTargets.length === 1) {
                            targetSelect.value = String(activeTargets[0].id);
                        }
                        updatePreview();
                    }

                    function loadBatches() {
                        var variantId = variantSelect.value;
                        var sourceUnitId = sourceSelect.value;
                        currentBatches = [];
                        batchSelect.innerHTML = '<option value="">Đang tải danh sách lô...</option>';
                        batchSelect.disabled = true;

                        if (!variantId || !sourceUnitId) {
                            batchSelect.innerHTML = '<option value="">— Chọn đơn vị nguồn để tải lô —</option>';
                            updatePreview();
                            return;
                        }

                        fetch(optionsUrl + '?variant_id=' + encodeURIComponent(variantId) + '&source_unit_id=' + encodeURIComponent(sourceUnitId), {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                        })
                            .then(function (r) { return r.json(); })
                            .then(function (json) {
                                currentBatches = (json && json.data && json.data.batches) ? json.data.batches : [];
                                batchSelect.innerHTML = '';
                                if (currentBatches.length === 0) {
                                    batchSelect.innerHTML = '<option value="">Không có lô khả dụng cho đơn vị nguồn này</option>';
                                    batchSelect.disabled = true;
                                } else {
                                    currentBatches.forEach(function (b) {
                                        var opt = document.createElement('option');
                                        opt.value = b.batch_id;
                                        var exp = b.expires_on ? ('HSD ' + b.expires_on) : 'Không HSD';
                                        var tag = b.is_fefo_recommended ? '[Đề xuất FEFO] ' : '';
                                        opt.textContent = tag + b.batch_code + ' · ' + exp + ' · Khả dụng: ' + b.available_quantity + ' · Vốn/đv: ' + formatVnd(parseFloat(b.unit_cost));
                                        batchSelect.appendChild(opt);
                                    });
                                    batchSelect.disabled = false;
                                }
                                updatePreview();
                            })
                            .catch(function () {
                                batchSelect.innerHTML = '<option value="">Lỗi tải danh sách lô</option>';
                                batchSelect.disabled = true;
                            });
                    }

                    variantSelect.addEventListener('change', function () {
                        var vid = parseInt(variantSelect.value, 10);
                        var found = variantsData.find(function (v) { return v.variant_id === vid; });
                        currentUnits = found ? found.units : [];
                        currentBatches = [];

                        sourceSelect.innerHTML = '<option value="">— Chọn đơn vị nguồn —</option>';
                        targetSelect.innerHTML = '<option value="">— Chọn đơn vị đích —</option>';
                        batchSelect.innerHTML = '<option value="">— Chọn đơn vị nguồn để tải lô —</option>';
                        targetSelect.disabled = true;
                        batchSelect.disabled = true;

                        if (currentUnits.length === 0) {
                            sourceSelect.disabled = true;
                            updatePreview();
                            return;
                        }

                        currentUnits.forEach(function (u) {
                            var opt = document.createElement('option');
                            opt.value = u.id;
                            opt.textContent = u.name + ' (x' + u.factor + ')' + (u.is_active ? '' : ' [Ngừng bán]');
                            sourceSelect.appendChild(opt);
                        });
                        sourceSelect.disabled = false;
                        updatePreview();
                    });

                    sourceSelect.addEventListener('change', function () {
                        populateTargetUnits();
                        loadBatches();
                    });

                    targetSelect.addEventListener('change', updatePreview);
                    batchSelect.addEventListener('change', updatePreview);
                    qtyInput.addEventListener('input', updatePreview);
                });
            </script>
        @endpush
    @endif
</x-layouts.admin>
