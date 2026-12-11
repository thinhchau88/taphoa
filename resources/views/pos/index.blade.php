<x-layouts.admin title="Bán hàng tại quầy (POS)" :breadcrumbs="[['label' => 'Bán hàng'], ['label' => 'POS']]">
    <x-slot:actions>
        <x-admin.button :href="route('pos.orders.index')" variant="outline" icon="ti-history">Lịch sử đơn POS</x-admin.button>
    </x-slot:actions>

    <div class="row g-3" id="pos-app">
        {{-- Left: Search, Category Filters & Product Grid --}}
        <div class="col-lg-7">
            <x-admin.card class="mb-3">
                <div class="row g-2 align-items-center mb-3">
                    <div class="col-md-7">
                        <div class="input-icon">
                            <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                            <input type="text" id="pos-product-search" class="form-control" placeholder="Tìm tên sản phẩm, SKU hoặc quét mã vạch (Enter)..." autofocus>
                        </div>
                    </div>
                    <div class="col-md-5">
                        <select id="pos-category-filter" class="form-select">
                            <option value="">Tất cả danh mục</option>
                            @foreach ($categories as $cat)
                                <option value="{{ $cat->id }}">{{ str_repeat('— ', $cat->depth) }}{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div id="pos-product-grid" class="row g-2" style="max-height: 68vh; overflow-y: auto;">
                    @foreach ($initialProducts as $item)
                        <div class="col-sm-6 col-md-4">
                            <div class="card card-sm h-100 pos-product-card {{ $item->availableQuantity <= 0 || ! $item->hasPrice ? 'opacity-50' : '' }}"
                                 data-unit-id="{{ $item->variantUnitId }}"
                                 style="cursor: {{ $item->availableQuantity > 0 && $item->hasPrice ? 'pointer' : 'not-allowed' }};">
                                <div class="card-body p-2 d-flex flex-column justify-content-between">
                                    <div>
                                        <div class="fw-semibold text-truncate" title="{{ $item->productName }}">{{ $item->productName }}</div>
                                        <div class="small text-secondary text-truncate">
                                            {{ $item->variantName ? $item->variantName . ' · ' : '' }}{{ $item->unitName }}
                                        </div>
                                        <div class="small text-muted"><code>{{ $item->sku }}</code></div>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top">
                                        <span class="fw-bold text-primary">
                                            {{ $item->hasPrice ? number_format((float) $item->unitPrice, 0, ',', '.') . ' ₫' : 'Chưa có giá' }}
                                        </span>
                                        <span class="badge {{ $item->availableQuantity > 0 ? 'bg-green-lt' : 'bg-red-lt' }}">
                                            Tồn: {{ $item->availableQuantity }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-admin.card>
        </div>

        {{-- Right: Customer, Cart, Discounts & Payment --}}
        <div class="col-lg-5">
            <x-admin.card title="Khách hàng" class="mb-3">
                <div class="input-group input-group-sm mb-2">
                    <input type="text" id="pos-customer-search" class="form-control" placeholder="Tìm khách theo tên hoặc SĐT...">
                    <button type="button" id="pos-customer-search-btn" class="btn btn-outline-secondary">Tìm</button>
                </div>
                <select id="pos-customer-select" class="form-select form-select-sm mb-2">
                    @foreach ($initialCustomers as $c)
                        <option value="{{ $c->id }}" @selected($c->id === $cart['customer']->id)>
                            {{ $c->name }}{{ $c->phone ? ' (' . $c->phone . ')' : '' }} — {{ $c->customerGroupName }}
                        </option>
                    @endforeach
                </select>
                <div id="pos-customer-meta" class="small text-secondary d-flex flex-wrap gap-2">
                    <span>Nhóm: <strong id="pos-cust-group">{{ $cart['customer']->customerGroupName }}</strong></span>
                    <span>Bảng giá: <strong id="pos-cust-pricelist">{{ $cart['customer']->effectivePriceListName }}</strong></span>
                    <span>Nợ hiện tại: <strong id="pos-cust-debt" class="text-danger">{{ number_format((float) $cart['customer']->outstandingDebt, 0, ',', '.') }} ₫</strong></span>
                </div>
            </x-admin.card>

            <x-admin.card title="Giỏ hàng hiện tại" class="mb-3">
                <x-slot:actions>
                    <button type="button" id="pos-clear-cart-btn" class="btn btn-sm btn-outline-danger">Xóa giỏ</button>
                </x-slot:actions>

                <div id="pos-cart-alert" class="alert alert-danger py-2 d-none"></div>

                <div class="table-responsive" style="max-height: 28vh; overflow-y: auto;">
                    <table class="table table-sm table-vcenter mb-0">
                        <thead>
                            <tr>
                                <th>Hàng hóa</th>
                                <th style="width: 95px;">SL</th>
                                <th class="text-end">Thành tiền</th>
                                <th style="width: 32px;"></th>
                            </tr>
                        </thead>
                        <tbody id="pos-cart-items"></tbody>
                    </table>
                </div>

                <div class="border-top pt-2 mt-2 small">
                    <div class="d-flex justify-content-between">
                        <span>Tạm tính:</span>
                        <strong id="pos-subtotal">0 ₫</strong>
                    </div>
                    @if ($cart['can_discount'])
                        <div class="d-flex justify-content-between align-items-center mt-1">
                            <span>Giảm giá đơn (₫):</span>
                            <div class="input-group input-group-sm" style="width: 160px;">
                                <input type="number" id="pos-order-discount" min="0" step="1000" value="{{ (int) $cart['order_discount_amount'] }}" class="form-control text-end">
                                <button type="button" id="pos-apply-discount-btn" class="btn btn-outline-primary">Áp dụng</button>
                            </div>
                        </div>
                    @endif
                    <div class="d-flex justify-content-between fs-4 mt-2 pt-2 border-top">
                        <span>Khách phải trả:</span>
                        <strong class="text-primary" id="pos-grand-total">0 ₫</strong>
                    </div>
                </div>
            </x-admin.card>

            <x-admin.card title="Thanh toán & Xuất hóa đơn">
                <div class="row g-2 mb-2">
                    <div class="col-5">
                        <select id="pos-pay-method-1" class="form-select form-select-sm">
                            <option value="CASH">Tiền mặt</option>
                            <option value="BANK_TRANSFER">Chuyển khoản</option>
                            <option value="MOMO">Ví MoMo</option>
                            <option value="ZALOPAY">ZaloPay</option>
                            <option value="CREDIT">Ghi nợ (Công nợ)</option>
                        </select>
                    </div>
                    <div class="col-7">
                        <input type="number" id="pos-pay-amount-1" min="0" step="1000" class="form-control form-control-sm text-end" placeholder="Số tiền thanh toán">
                    </div>
                </div>
                <div class="row g-2 mb-2" id="pos-split-row">
                    <div class="col-5">
                        <select id="pos-pay-method-2" class="form-select form-select-sm">
                            <option value="">+ Thanh toán kết hợp...</option>
                            <option value="CASH">Tiền mặt</option>
                            <option value="BANK_TRANSFER">Chuyển khoản</option>
                            <option value="MOMO">Ví MoMo</option>
                            <option value="ZALOPAY">ZaloPay</option>
                        </select>
                    </div>
                    <div class="col-7">
                        <input type="number" id="pos-pay-amount-2" min="0" step="1000" class="form-control form-control-sm text-end" placeholder="Số tiền phụ (nếu có)">
                    </div>
                </div>
                <div class="mb-2">
                    <input type="text" id="pos-checkout-note" class="form-control form-control-sm" placeholder="Ghi chú đơn hàng...">
                </div>
                <button type="button" id="pos-checkout-btn" class="btn btn-primary w-100">
                    <i class="ti ti-check me-1"></i> Hoàn tất &amp; In hóa đơn
                </button>
                <div id="pos-checkout-success" class="alert alert-success mt-2 mb-0 d-none">
                    <div class="fw-bold">Đã tạo đơn hàng <code id="pos-done-code"></code>!</div>
                    <a id="pos-receipt-link" href="#" target="_blank" class="btn btn-sm btn-success mt-1">
                        <i class="ti ti-printer me-1"></i> In hóa đơn
                    </a>
                </div>
            </x-admin.card>
        </div>
    </div>

    @push('scripts')
    <script>
        (function () {
            const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const esc = (val) => String(val ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
            const fmt = (val) => new Intl.NumberFormat('vi-VN').format(Math.round(Number(val || 0))) + ' ₫';
            let currentCart = @json($cart);

            function showError(msg) {
                const box = document.getElementById('pos-cart-alert');
                box.textContent = msg;
                box.classList.remove('d-none');
                setTimeout(() => box.classList.add('d-none'), 5000);
            }

            async function api(url, method = 'GET', body = null) {
                const opts = {
                    method,
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                };
                if (body !== null) {
                    opts.headers['Content-Type'] = 'application/json';
                    opts.body = JSON.stringify(body);
                }
                const res = await fetch(url, opts);
                const json = await res.json();
                if (!res.ok || json.ok === false) {
                    throw new Error(json.message || 'Có lỗi xảy ra.');
                }
                return json;
            }

            function renderCart(cart) {
                currentCart = cart;
                const tbody = document.getElementById('pos-cart-items');
                tbody.innerHTML = '';

                if (!cart.items || cart.items.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="4" class="text-center text-secondary py-3">Chưa có sản phẩm trong giỏ.</td></tr>';
                } else {
                    cart.items.forEach((item) => {
                        const tr = document.createElement('tr');
                        tr.innerHTML = `
                            <td>
                                <div class="fw-semibold">${esc(item.product_name)}</div>
                                <div class="small text-secondary">${esc(item.unit_name)} · ${fmt(item.unit_price)}</div>
                            </td>
                            <td>
                                <input type="number" min="1" max="${item.available_quantity}" value="${item.quantity}"
                                    class="form-control form-control-sm text-center pos-qty-input"
                                    data-unit-id="${item.variant_unit_id}">
                            </td>
                            <td class="text-end fw-semibold">${fmt(item.net_amount)}</td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-link text-danger p-0 pos-remove-btn" data-unit-id="${item.variant_unit_id}">
                                    <i class="ti ti-x"></i>
                                </button>
                            </td>
                        `;
                        tbody.appendChild(tr);
                    });
                }

                document.getElementById('pos-subtotal').textContent = fmt(cart.items_subtotal);
                document.getElementById('pos-grand-total').textContent = fmt(cart.grand_total);
                document.getElementById('pos-cust-group').textContent = cart.customer.customerGroupName;
                document.getElementById('pos-cust-pricelist').textContent = cart.customer.effectivePriceListName;
                document.getElementById('pos-cust-debt').textContent = fmt(cart.customer.outstandingDebt);

                const pay1 = document.getElementById('pos-pay-amount-1');
                if (pay1) {
                    pay1.value = Math.round(Number(cart.grand_total || 0));
                }
            }

            function renderProducts(products) {
                const grid = document.getElementById('pos-product-grid');
                grid.innerHTML = '';
                if (!products.length) {
                    grid.innerHTML = '<div class="col-12 text-center text-secondary py-4">Không tìm thấy sản phẩm phù hợp.</div>';
                    return;
                }
                products.forEach((item) => {
                    const disabled = item.availableQuantity <= 0 || !item.hasPrice;
                    const col = document.createElement('div');
                    col.className = 'col-sm-6 col-md-4';
                    col.innerHTML = `
                        <div class="card card-sm h-100 pos-product-card ${disabled ? 'opacity-50' : ''}"
                             data-unit-id="${item.variantUnitId}"
                             style="cursor: ${disabled ? 'not-allowed' : 'pointer'};">
                            <div class="card-body p-2 d-flex flex-column justify-content-between">
                                <div>
                                    <div class="fw-semibold text-truncate">${esc(item.productName)}</div>
                                    <div class="small text-secondary text-truncate">${item.variantName ? esc(item.variantName) + ' · ' : ''}${esc(item.unitName)}</div>
                                    <div class="small text-muted"><code>${esc(item.sku)}</code></div>
                                </div>
                                <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top">
                                    <span class="fw-bold text-primary">${item.hasPrice ? fmt(item.unitPrice) : 'Chưa có giá'}</span>
                                    <span class="badge ${item.availableQuantity > 0 ? 'bg-green-lt' : 'bg-red-lt'}">Tồn: ${item.availableQuantity}</span>
                                </div>
                            </div>
                        </div>
                    `;
                    grid.appendChild(col);
                });
            }

            async function refreshProducts() {
                const q = document.getElementById('pos-product-search').value;
                const cat = document.getElementById('pos-category-filter').value;
                const params = new URLSearchParams();
                if (q) params.set('q', q);
                if (cat) params.set('category_id', cat);
                const res = await api(`{{ route('pos.products') }}?` + params.toString());
                renderProducts(res.data);
            }

            document.getElementById('pos-product-search').addEventListener('input', refreshProducts);
            document.getElementById('pos-category-filter').addEventListener('change', refreshProducts);

            document.getElementById('pos-product-grid').addEventListener('click', async (e) => {
                const card = e.target.closest('.pos-product-card');
                if (!card || card.classList.contains('opacity-50')) return;
                try {
                    const res = await api(`{{ route('pos.cart.items.add') }}`, 'POST', {
                        variant_unit_id: Number(card.dataset.unitId),
                        quantity: 1,
                    });
                    renderCart(res.data);
                } catch (err) {
                    showError(err.message);
                }
            });

            document.getElementById('pos-cart-items').addEventListener('change', async (e) => {
                if (!e.target.classList.contains('pos-qty-input')) return;
                const unitId = e.target.dataset.unitId;
                try {
                    const res = await api(`{{ url('/pos/cart/items') }}/${unitId}`, 'PATCH', {
                        quantity: Number(e.target.value),
                    });
                    renderCart(res.data);
                } catch (err) {
                    showError(err.message);
                    renderCart(currentCart);
                }
            });

            document.getElementById('pos-cart-items').addEventListener('click', async (e) => {
                const btn = e.target.closest('.pos-remove-btn');
                if (!btn) return;
                const unitId = btn.dataset.unitId;
                try {
                    const res = await api(`{{ url('/pos/cart/items') }}/${unitId}`, 'DELETE');
                    renderCart(res.data);
                } catch (err) {
                    showError(err.message);
                }
            });

            document.getElementById('pos-customer-search-btn').addEventListener('click', async () => {
                const q = document.getElementById('pos-customer-search').value;
                const res = await api(`{{ route('pos.customers') }}?q=` + encodeURIComponent(q));
                const sel = document.getElementById('pos-customer-select');
                sel.innerHTML = '';
                res.data.forEach((c) => {
                    const opt = document.createElement('option');
                    opt.value = c.id;
                    opt.textContent = `${c.name}${c.phone ? ' (' + c.phone + ')' : ''} — ${c.customerGroupName}`;
                    sel.appendChild(opt);
                });
            });

            document.getElementById('pos-customer-select').addEventListener('change', async (e) => {
                try {
                    const res = await api(`{{ route('pos.cart.customer') }}`, 'POST', {
                        customer_id: Number(e.target.value),
                    });
                    renderCart(res.data);
                    await refreshProducts();
                } catch (err) {
                    showError(err.message);
                }
            });

            const discountBtn = document.getElementById('pos-apply-discount-btn');
            if (discountBtn) {
                discountBtn.addEventListener('click', async () => {
                    try {
                        const res = await api(`{{ route('pos.cart.discount') }}`, 'POST', {
                            order_discount_amount: Number(document.getElementById('pos-order-discount').value || 0),
                        });
                        renderCart(res.data);
                    } catch (err) {
                        showError(err.message);
                    }
                });
            }

            document.getElementById('pos-clear-cart-btn').addEventListener('click', async () => {
                const res = await api(`{{ route('pos.cart.clear') }}`, 'POST');
                renderCart(res.data);
            });

            document.getElementById('pos-checkout-btn').addEventListener('click', async () => {
                const payments = [];
                const m1 = document.getElementById('pos-pay-method-1').value;
                const a1 = Number(document.getElementById('pos-pay-amount-1').value || 0);
                if (m1) payments.push({ method_code: m1, amount: a1 });

                const m2 = document.getElementById('pos-pay-method-2').value;
                const a2 = Number(document.getElementById('pos-pay-amount-2').value || 0);
                if (m2 && a2 > 0) payments.push({ method_code: m2, amount: a2 });

                try {
                    const res = await api(`{{ route('pos.checkout') }}`, 'POST', {
                        payments,
                        note: document.getElementById('pos-checkout-note').value,
                        idempotency_key: 'pos-' + Date.now() + '-' + Math.random().toString(36).slice(2, 7),
                    });
                    document.getElementById('pos-done-code').textContent = res.data.order_code;
                    document.getElementById('pos-receipt-link').href = res.data.receipt_url;
                    document.getElementById('pos-checkout-success').classList.remove('d-none');
                    renderCart(res.cart);
                    await refreshProducts();
                } catch (err) {
                    showError(err.message);
                }
            });

            renderCart(currentCart);
        })();
    </script>
    @endpush
</x-layouts.admin>
