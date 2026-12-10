<x-layouts.admin title="Điều chỉnh & Kiểm kê kho" :breadcrumbs="[['label' => 'Tồn kho', 'url' => route('admin.inventory.index')], ['label' => 'Điều chỉnh kho']]">
    <div class="row row-cards">
        @if (auth('admin')->user()?->can('inventory.adjust.create'))
            <div class="col-md-4">
                <x-admin.card title="Tạo phiếu điều chỉnh">
                    <form method="post" action="{{ route('admin.stock-adjustments.store') }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label required" for="type">Loại điều chỉnh</label>
                            <select name="type" id="type" class="form-select" required>
                                @foreach ($types as $t)
                                    <option value="{{ $t->value }}">{{ $t->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label required" for="variant_unit_id">Sản phẩm / Đơn vị</label>
                            <select name="variant_unit_id" id="variant_unit_id" class="form-select" required>
                                @foreach ($sellableUnits as $u)
                                    <option value="{{ $u->variantUnitId }}">{{ $u->productName }} — {{ $u->unitName }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="batch_id">Lô hàng (bắt buộc nếu giảm)</label>
                            <select name="batch_id" id="batch_id" class="form-select">
                                <option value="">— Tạo lô mới (khi tăng) —</option>
                                @foreach ($balances as $b)
                                    <option value="{{ $b->batchId }}">{{ $b->batchCode }} (Khả dụng: {{ $b->availableQuantity }})</option>
                                @endforeach
                            </select>
                        </div>
                        <x-admin.input name="quantity_change" type="number" label="Số lượng thay đổi (+ tăng / - giảm)" required />
                        <x-admin.input name="unit_cost" type="number" label="Đơn giá vốn (khi tăng lô mới)" value="0" min="0" />
                        <x-admin.input name="reason" label="Lý do điều chỉnh" required />
                        <x-admin.button type="submit" variant="primary">Tạo phiếu nháp</x-admin.button>
                    </form>
                </x-admin.card>
            </div>
        @endif

        <div class="{{ auth('admin')->user()?->can('inventory.adjust.create') ? 'col-md-8' : 'col-12' }}">
            <x-admin.card title="Danh sách phiếu điều chỉnh">
                <x-admin.table>
                    <thead>
                        <tr>
                            <th>Mã phiếu</th>
                            <th>Loại</th>
                            <th>Lý do</th>
                            <th>Ảnh hưởng giá trị</th>
                            <th>Trạng thái</th>
                            <th class="text-end">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($adjustments as $adj)
                            <tr>
                                <td><code>{{ $adj->code }}</code></td>
                                <td>{{ $adj->type->label() }}</td>
                                <td>{{ $adj->reason }}</td>
                                <td>@money($adj->totalCostImpact)</td>
                                <td><span class="badge {{ $adj->status->value === 'POSTED' ? 'bg-green-lt' : 'bg-yellow-lt' }}">{{ $adj->status->label() }}</span></td>
                                <td class="text-end">
                                    @if ($adj->status->value === 'DRAFT')
                                        @if (auth('admin')->user()?->can('inventory.adjust.post'))
                                            <form method="post" action="{{ route('admin.stock-adjustments.post', $adj->id) }}" class="d-inline">
                                                @csrf
                                                <x-admin.button type="submit" variant="primary" size="sm">Xác nhận</x-admin.button>
                                            </form>
                                        @endif
                                        @if (auth('admin')->user()?->can('inventory.adjust.create'))
                                            <form method="post" action="{{ route('admin.stock-adjustments.cancel', $adj->id) }}" class="d-inline">
                                                @csrf
                                                <x-admin.button type="submit" variant="danger" size="sm">Hủy</x-admin.button>
                                            </form>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-secondary py-4">Chưa có phiếu điều chỉnh nào.</td></tr>
                        @endforelse
                    </tbody>
                </x-admin.table>
            </x-admin.card>
        </div>
    </div>
</x-layouts.admin>
