<x-layouts.admin title="Chuyển đổi đơn vị tồn kho" :breadcrumbs="[['label' => 'Kho hàng', 'url' => route('admin.inventory.index')], ['label' => 'Chuyển đổi đơn vị']]">
    <x-slot:actions>
        <x-admin.button :href="route('admin.stock-conversions.create')" variant="primary">
            <i class="ti ti-arrows-exchange me-1"></i> Tạo phiếu chuyển đổi
        </x-admin.button>
    </x-slot:actions>

    <x-admin.card title="Bộ lọc phiếu chuyển đổi">
        <form method="get" action="{{ route('admin.stock-conversions.index') }}" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label" for="filter-q">Mã phiếu / Lý do</label>
                <input type="text" id="filter-q" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="CV-..., lý do...">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="filter-type">Loại phiếu</label>
                <select id="filter-type" name="type" class="form-select">
                    <option value="">Tất cả</option>
                    <option value="original" @selected($filters['type'] === 'original')>Phiếu chuyển đổi</option>
                    <option value="reversal" @selected($filters['type'] === 'reversal')>Phiếu hủy ngược</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="filter-from">Từ ngày</label>
                <input type="date" id="filter-from" name="from" value="{{ $filters['from'] }}" class="form-control">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="filter-to">Đến ngày</label>
                <input type="date" id="filter-to" name="to" value="{{ $filters['to'] }}" class="form-control">
            </div>
            <div class="col-md-2 d-flex gap-2">
                <x-admin.button type="submit" variant="primary" class="w-100">Lọc</x-admin.button>
                <a href="{{ route('admin.stock-conversions.index') }}" class="btn btn-outline-secondary">Xóa</a>
            </div>
        </form>
    </x-admin.card>

    <x-admin.card title="Lịch sử chuyển đổi đơn vị ({{ $conversions->total() }})" class="mt-3">
        @if ($conversions->count() === 0)
            <div class="empty py-4">
                <p class="empty-title">Chưa có phiếu chuyển đổi đơn vị nào</p>
                <p class="empty-subtitle text-secondary">
                    Tạo phiếu chuyển đổi khi cần tách thùng thành chai/lốc hoặc gộp đơn vị trong cùng một lô hàng.
                </p>
                <div class="empty-action">
                    <x-admin.button :href="route('admin.stock-conversions.create')" variant="primary">Tạo phiếu chuyển đổi đầu tiên</x-admin.button>
                </div>
            </div>
        @else
            <x-admin.table>
                <thead>
                    <tr>
                        <th>Mã phiếu</th>
                        <th>Thời gian</th>
                        <th>Nội dung chuyển đổi</th>
                        <th class="text-end">Giá vốn chuyển</th>
                        <th>Loại / Trạng thái</th>
                        <th>Người thực hiện</th>
                        <th class="text-end">Chi tiết</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($conversions as $conv)
                        <tr>
                            <td>
                                <a href="{{ route('admin.stock-conversions.show', $conv->id) }}" class="fw-semibold text-decoration-none">
                                    <code>{{ $conv->code }}</code>
                                </a>
                            </td>
                            <td class="text-nowrap small">{{ $conv->convertedAt }}</td>
                            <td>
                                @foreach ($conv->items as $item)
                                    <div class="small mb-1">
                                        <strong>{{ $item->productName ?? 'Biến thể #'.$item->productVariantId }}</strong>
                                        @if ($item->variantName)
                                            <span class="text-secondary">({{ $item->variantName }})</span>
                                        @endif
                                        <div>
                                            <span class="badge bg-orange-lt">{{ number_format($item->sourceQuantity) }} {{ $item->sourceUnitName }}</span>
                                            <i class="ti ti-arrow-right mx-1"></i>
                                            <span class="badge bg-teal-lt">{{ number_format($item->targetQuantity) }} {{ $item->targetUnitName }}</span>
                                            <span class="text-secondary ms-1">Lô <code>{{ $item->batchCode }}</code></span>
                                        </div>
                                    </div>
                                @endforeach
                                <div class="small text-secondary">Lý do: {{ $conv->reason }}</div>
                            </td>
                            <td class="text-end text-nowrap fw-semibold">
                                {{ number_format((float) $conv->totalCostMoved, 0, ',', '.') }} ₫
                            </td>
                            <td>
                                @if ($conv->reversesConversionId !== null)
                                    <span class="badge bg-purple-lt">Phiếu hủy ngược</span>
                                    @if ($conv->reversesConversionCode)
                                        <div class="small text-secondary">Hủy <code>{{ $conv->reversesConversionCode }}</code></div>
                                    @endif
                                @elseif ($conv->reversedByConversionId !== null)
                                    <span class="badge bg-red-lt">Đã hủy ngược</span>
                                    @if ($conv->reversedByConversionCode)
                                        <div class="small text-secondary">Bởi <code>{{ $conv->reversedByConversionCode }}</code></div>
                                    @endif
                                @else
                                    <span class="badge bg-green-lt">Đã ghi sổ</span>
                                @endif
                            </td>
                            <td class="small">{{ $conv->createdByAdminName ?? '#'.$conv->createdByAdminId }}</td>
                            <td class="text-end">
                                <a href="{{ route('admin.stock-conversions.show', $conv->id) }}" class="btn btn-sm btn-outline-primary">Xem</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-admin.table>

            <div class="mt-3">
                {{ $conversions->links() }}
            </div>
        @endif
    </x-admin.card>
</x-layouts.admin>
