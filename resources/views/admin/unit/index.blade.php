<x-layouts.admin title="Đơn vị tính" :breadcrumbs="[['label' => 'Hàng hóa'], ['label' => 'Đơn vị tính']]">
    <div class="row row-cards">
        @if (auth('admin')->user()?->can('products.create'))
            <div class="col-md-4">
                <x-admin.card title="Thêm đơn vị tính mới">
                    <form method="post" action="{{ route('admin.units.store') }}">
                        @csrf
                        <x-admin.input
                            name="name"
                            label="Tên đơn vị tính"
                            placeholder="VD: Thùng 12, Lốc 4, Vỉ, Bịch..."
                            required
                        />
                        <x-admin.input
                            name="code"
                            label="Mã đơn vị (tùy chọn)"
                            placeholder="Để trống tự tạo, VD: THUNG12"
                            hint="Chữ in hoa không dấu, dùng để định danh duy nhất."
                        />
                        <x-admin.input
                            name="symbol"
                            label="Ký hiệu hiển thị (tùy chọn)"
                            placeholder="VD: thùng, lốc, vỉ..."
                            hint="Để trống sẽ tự lấy theo tên đơn vị."
                        />
                        <x-admin.button type="submit" variant="primary" icon="ti-plus">Thêm đơn vị</x-admin.button>
                    </form>
                </x-admin.card>
            </div>
        @endif

        <div class="{{ auth('admin')->user()?->can('products.create') ? 'col-md-8' : 'col-12' }}">
            <x-admin.card title="Danh sách đơn vị tính ({{ count($units) }})">
                <x-admin.table>
                    <thead>
                        <tr>
                            <th>Mã</th>
                            <th>Tên đơn vị</th>
                            <th>Ký hiệu</th>
                            <th class="text-center">Đang dùng</th>
                            @if (auth('admin')->user()?->can('products.update'))
                                <th class="text-end">Thao tác</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($units as $unit)
                            <tr>
                                <td><code>{{ $unit->code }}</code></td>
                                @if (auth('admin')->user()?->can('products.update'))
                                    <td colspan="2">
                                        <form method="post" action="{{ route('admin.units.update', $unit->id) }}" class="d-flex gap-2 align-items-center" id="unit-edit-form-{{ $unit->id }}">
                                            @csrf
                                            @method('PUT')
                                            <input
                                                type="text"
                                                name="name"
                                                value="{{ $unit->name }}"
                                                maxlength="50"
                                                required
                                                class="form-control form-control-sm"
                                                aria-label="Tên đơn vị {{ $unit->code }}"
                                            >
                                            <input
                                                type="text"
                                                name="symbol"
                                                value="{{ $unit->symbol }}"
                                                maxlength="20"
                                                class="form-control form-control-sm"
                                                style="max-width: 110px;"
                                                aria-label="Ký hiệu {{ $unit->code }}"
                                            >
                                        </form>
                                    </td>
                                @else
                                    <td class="fw-semibold">{{ $unit->name }}</td>
                                    <td class="text-secondary">{{ $unit->symbol }}</td>
                                @endif
                                <td class="text-center">
                                    @if ($unit->usageCount > 0)
                                        <span class="badge bg-azure-lt">{{ $unit->usageCount }} SP</span>
                                    @else
                                        <span class="text-secondary small">0</span>
                                    @endif
                                </td>
                                @if (auth('admin')->user()?->can('products.update'))
                                    <td class="text-end text-nowrap">
                                        <button type="submit" form="unit-edit-form-{{ $unit->id }}" class="btn btn-sm btn-outline-primary">
                                            Lưu
                                        </button>
                                        @if ($unit->usageCount === 0)
                                            <form method="post" action="{{ route('admin.units.destroy', $unit->id) }}" class="d-inline" onsubmit="return confirm('Xóa đơn vị tính {{ $unit->name }}?');">
                                                @csrf
                                                @method('DELETE')
                                                <x-admin.button type="submit" variant="danger" size="sm">Xóa</x-admin.button>
                                            </form>
                                        @else
                                            <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="Không thể xóa vì đang được sản phẩm sử dụng">Xóa</button>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-secondary py-4">Chưa có đơn vị tính nào.</td></tr>
                        @endforelse
                    </tbody>
                </x-admin.table>
            </x-admin.card>
        </div>
    </div>
</x-layouts.admin>
