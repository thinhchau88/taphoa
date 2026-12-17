@php
    $selectedUnitId = (int) old('product_variant_unit_id', 0);
    $unitOptions = [];
    $selectedLabel = '';
    foreach ($sellableUnits as $u) {
        $label = trim($u->productName.($u->variantName ? ' ('.$u->variantName.')' : '').' — '.$u->unitName.' ['.$u->sku.']');
        $unitOptions[] = [
            'id' => $u->variantUnitId,
            'label' => $label,
            'productName' => $u->productName,
            'variantName' => $u->variantName ?: 'Mặc định',
            'unitName' => $u->unitName,
            'sku' => $u->sku,
            'search' => mb_strtolower($label),
        ];
        if ($selectedUnitId === $u->variantUnitId) {
            $selectedLabel = $label;
        }
    }
@endphp
<x-layouts.admin :title="'Bảng giá: '.$priceList->name" :breadcrumbs="[['label' => 'Bảng giá', 'url' => route('admin.price-lists.index')], ['label' => $priceList->code]]">
    <div class="row row-cards">
        @if (auth('admin')->user()?->can('pricing.manage'))
            <div class="col-md-4">
                <x-admin.card title="Cấu hình bảng giá">
                    <form method="post" action="{{ route('admin.price-lists.update', $priceList->id) }}">
                        @csrf
                        @method('PUT')
                        <x-admin.input name="name" label="Tên bảng giá" :value="$priceList->name" required />
                        <x-admin.textarea name="description" label="Mô tả" :value="$priceList->description" />
                        <x-admin.input name="starts_at" type="datetime-local" label="Hiệu lực từ" :value="app(\App\Shared\Support\BusinessTime::class)->formatDateTime($priceList->startsAt, 'Y-m-d\TH:i')" />
                        <x-admin.input name="ends_at" type="datetime-local" label="Hiệu lực đến" :value="app(\App\Shared\Support\BusinessTime::class)->formatDateTime($priceList->endsAt, 'Y-m-d\TH:i')" />
                        @if (! $priceList->isBase)
                            <x-admin.checkbox name="is_active" label="Hoạt động" :checked="$priceList->isActive" />
                        @endif
                        <div class="mt-3">
                            <x-admin.button type="submit" variant="primary">Cập nhật bảng giá</x-admin.button>
                        </div>
                    </form>
                </x-admin.card>

                <x-admin.card title="Thiết lập giá bán" class="mt-3">
                    <form method="post" action="{{ route('admin.price-lists.items.store', $priceList->id) }}" id="price-item-form">
                        @csrf
                        <div class="mb-3 position-relative" data-pricing-unit-combobox>
                            <label class="form-label required" for="pricing-unit-search">Sản phẩm / Biến thể / Đơn vị</label>
                            <input
                                type="hidden"
                                name="product_variant_unit_id"
                                id="product_variant_unit_id"
                                value="{{ $selectedUnitId > 0 ? $selectedUnitId : '' }}"
                                required
                            >
                            <div class="input-group">
                                <span class="input-group-text"><i class="ti ti-search"></i></span>
                                <input
                                    type="text"
                                    id="pricing-unit-search"
                                    class="form-control @error('product_variant_unit_id') is-invalid @enderror"
                                    placeholder="Tìm theo tên sản phẩm, SKU, biến thể, đơn vị..."
                                    value="{{ $selectedLabel }}"
                                    autocomplete="off"
                                    role="combobox"
                                    aria-expanded="false"
                                    aria-controls="pricing-unit-dropdown"
                                    aria-autocomplete="list"
                                >
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary {{ $selectedUnitId > 0 ? '' : 'd-none' }}"
                                    id="pricing-unit-clear"
                                    title="Xóa lựa chọn"
                                    aria-label="Xóa lựa chọn"
                                >
                                    <i class="ti ti-x"></i>
                                </button>
                            </div>
                            <div
                                id="pricing-unit-dropdown"
                                class="list-group position-absolute w-100 shadow-sm border bg-white d-none"
                                style="z-index: 1050; max-height: 260px; overflow-y: auto; top: 100%; left: 0;"
                                role="listbox"
                            ></div>
                            @error('product_variant_unit_id')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                            <div class="form-hint">Gõ tên sản phẩm hoặc mã SKU để lọc nhanh, dùng phím ↑/↓ và Enter để chọn.</div>
                        </div>
                        <x-admin.input name="min_quantity" type="number" label="Số lượng tối thiểu (bậc giá)" :value="old('min_quantity', 1)" min="1" required />
                        <x-admin.input name="price" type="number" label="Đơn giá (VND)" :value="old('price')" min="0" required />
                        <x-admin.input name="starts_at" type="datetime-local" label="Áp dụng từ (mặc định ngay)" />
                        <x-admin.input name="ends_at" type="datetime-local" label="Áp dụng đến" />
                        <x-admin.input name="change_reason" label="Lý do điều chỉnh" :value="old('change_reason')" />
                        <x-admin.button type="submit" variant="primary">Lưu giá</x-admin.button>
                    </form>
                </x-admin.card>
            </div>
        @endif

        <div class="{{ auth('admin')->user()?->can('pricing.manage') ? 'col-md-8' : 'col-12' }}">
            <x-admin.card title="Danh sách giá hiện hành">
                <x-admin.table>
                    <thead>
                        <tr>
                            <th>Đơn vị sản phẩm</th>
                            <th>Từ SL</th>
                            <th>Đơn giá</th>
                            <th>Hiệu lực</th>
                            <th>Lý do</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $unitMap = collect($sellableUnits)->keyBy('variantUnitId'); @endphp
                        @forelse ($items as $item)
                            @php $u = $unitMap->get($item->productVariantUnitId); @endphp
                            <tr>
                                <td>
                                    @if ($u)
                                        <div class="fw-semibold">{{ $u->productName }}</div>
                                        <div class="text-secondary small">{{ $u->variantName ?? 'Mặc định' }} · {{ $u->unitName }} (<code>{{ $u->sku }}</code>)</div>
                                    @else
                                        Unit #{{ $item->productVariantUnitId }}
                                    @endif
                                </td>
                                <td>≥ {{ $item->minQuantity }}</td>
                                <td class="fw-bold">@money($item->price)</td>
                                <td class="small text-secondary">
                                    @datetime($item->startsAt)
                                    @if ($item->endsAt)
                                        → @datetime($item->endsAt)
                                    @endif
                                </td>
                                <td class="small text-secondary">{{ $item->changeReason ?? '—' }}</td>
                                <td class="text-end"><a href="{{ route('admin.price-lists.edit', [$priceList->id, 'unit' => $item->productVariantUnitId]) }}">Lịch sử</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-secondary py-4">Chưa có dòng giá nào trong bảng giá này.</td></tr>
                        @endforelse
                    </tbody>
                </x-admin.table>
            </x-admin.card>

            @if ($historyUnitId)
                <x-admin.card title="Lịch sử giá của đơn vị #{{ $historyUnitId }}" class="mt-3">
                    <x-admin.table>
                        <thead><tr><th>Từ SL</th><th>Đơn giá</th><th>Hiệu lực</th><th>Lý do</th></tr></thead>
                        <tbody>
                            @forelse ($history as $h)
                                <tr>
                                    <td>≥ {{ $h->minQuantity }}</td>
                                    <td class="fw-bold">@money($h->price)</td>
                                    <td class="small text-secondary">@datetime($h->startsAt) → {{ $h->endsAt ? app(\App\Shared\Support\BusinessTime::class)->formatDateTime($h->endsAt) : 'hiện hành' }}</td>
                                    <td class="small">{{ $h->changeReason ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-secondary py-3">Chưa có lịch sử.</td></tr>
                            @endforelse
                        </tbody>
                    </x-admin.table>
                </x-admin.card>
            @endif
        </div>
    </div>

    @push('scripts')
        <script>
            (function () {
                const wrapper = document.querySelector('[data-pricing-unit-combobox]');
                if (!wrapper) return;

                const options = @json($unitOptions);
                const hiddenInput = document.getElementById('product_variant_unit_id');
                const searchInput = document.getElementById('pricing-unit-search');
                const clearBtn = document.getElementById('pricing-unit-clear');
                const dropdown = document.getElementById('pricing-unit-dropdown');
                const form = document.getElementById('price-item-form');

                let filtered = [];
                let activeIndex = -1;

                function openDropdown() {
                    dropdown.classList.remove('d-none');
                    searchInput.setAttribute('aria-expanded', 'true');
                }

                function closeDropdown() {
                    dropdown.classList.add('d-none');
                    searchInput.setAttribute('aria-expanded', 'false');
                    activeIndex = -1;
                }

                function selectOption(opt) {
                    hiddenInput.value = String(opt.id);
                    searchInput.value = opt.label;
                    clearBtn.classList.remove('d-none');
                    closeDropdown();
                }

                function renderDropdown(query) {
                    const kw = query.trim().toLowerCase();
                    filtered = kw === ''
                        ? options.slice(0, 50)
                        : options.filter(function (o) { return o.search.indexOf(kw) !== -1; }).slice(0, 50);

                    dropdown.innerHTML = '';
                    activeIndex = -1;

                    if (filtered.length === 0) {
                        const empty = document.createElement('div');
                        empty.className = 'list-group-item text-secondary small py-2';
                        empty.textContent = 'Không tìm thấy sản phẩm / đơn vị phù hợp.';
                        dropdown.appendChild(empty);
                        openDropdown();
                        return;
                    }

                    filtered.forEach(function (opt, idx) {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'list-group-item list-group-item-action py-2 px-3 text-start';
                        btn.setAttribute('role', 'option');
                        btn.dataset.index = String(idx);

                        const title = document.createElement('div');
                        title.className = 'fw-semibold small';
                        title.textContent = opt.productName;

                        const meta = document.createElement('div');
                        meta.className = 'text-secondary';
                        meta.style.fontSize = '12px';
                        meta.textContent = opt.variantName + ' · ' + opt.unitName + ' [' + opt.sku + ']';

                        btn.appendChild(title);
                        btn.appendChild(meta);

                        btn.addEventListener('mousedown', function (e) {
                            e.preventDefault();
                            selectOption(opt);
                        });

                        dropdown.appendChild(btn);
                    });

                    openDropdown();
                }

                function highlightIndex(idx) {
                    const items = dropdown.querySelectorAll('button.list-group-item');
                    items.forEach(function (el, i) {
                        el.classList.toggle('active', i === idx);
                    });
                    if (items[idx]) {
                        items[idx].scrollIntoView({ block: 'nearest' });
                    }
                }

                searchInput.addEventListener('focus', function () {
                    renderDropdown(searchInput.value);
                });

                searchInput.addEventListener('input', function () {
                    hiddenInput.value = '';
                    clearBtn.classList.toggle('d-none', searchInput.value === '');
                    renderDropdown(searchInput.value);
                });

                searchInput.addEventListener('keydown', function (e) {
                    if (dropdown.classList.contains('d-none')) {
                        if (e.key === 'ArrowDown') {
                            renderDropdown(searchInput.value);
                        }
                        return;
                    }

                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        if (filtered.length > 0) {
                            activeIndex = (activeIndex + 1) % filtered.length;
                            highlightIndex(activeIndex);
                        }
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        if (filtered.length > 0) {
                            activeIndex = (activeIndex - 1 + filtered.length) % filtered.length;
                            highlightIndex(activeIndex);
                        }
                    } else if (e.key === 'Enter') {
                        if (activeIndex >= 0 && filtered[activeIndex]) {
                            e.preventDefault();
                            selectOption(filtered[activeIndex]);
                        }
                    } else if (e.key === 'Escape') {
                        closeDropdown();
                    }
                });

                clearBtn.addEventListener('click', function () {
                    hiddenInput.value = '';
                    searchInput.value = '';
                    clearBtn.classList.add('d-none');
                    searchInput.focus();
                    renderDropdown('');
                });

                document.addEventListener('click', function (e) {
                    if (!wrapper.contains(e.target)) {
                        closeDropdown();
                    }
                });

                form?.addEventListener('submit', function (e) {
                    if (!hiddenInput.value) {
                        e.preventDefault();
                        searchInput.focus();
                        renderDropdown(searchInput.value);
                    }
                });
            })();
        </script>
    @endpush
</x-layouts.admin>
