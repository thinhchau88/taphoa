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
                    <form method="post" action="{{ route('admin.price-lists.items.store', $priceList->id) }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label required" for="product_variant_unit_id">Sản phẩm / Biến thể / Đơn vị</label>
                            <select name="product_variant_unit_id" id="product_variant_unit_id" class="form-select" required>
                                @foreach ($sellableUnits as $u)
                                    <option value="{{ $u->variantUnitId }}">
                                        {{ $u->productName }} {{ $u->variantName ? '('.$u->variantName.')' : '' }} — {{ $u->unitName }} [{{ $u->sku }}]
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <x-admin.input name="min_quantity" type="number" label="Số lượng tối thiểu (bậc giá)" value="1" min="1" required />
                        <x-admin.input name="price" type="number" label="Đơn giá (VND)" min="0" required />
                        <x-admin.input name="starts_at" type="datetime-local" label="Áp dụng từ (mặc định ngay)" />
                        <x-admin.input name="ends_at" type="datetime-local" label="Áp dụng đến" />
                        <x-admin.input name="change_reason" label="Lý do điều chỉnh" />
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
</x-layouts.admin>
