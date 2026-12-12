<x-layouts.admin :title="'Phiếu chuyển đổi '.$conversion->code" :breadcrumbs="[
    ['label' => 'Kho hàng', 'url' => route('admin.inventory.index')],
    ['label' => 'Chuyển đổi đơn vị', 'url' => route('admin.stock-conversions.index')],
    ['label' => $conversion->code],
]">
    <x-slot:actions>
        <x-admin.button :href="route('admin.stock-conversions.index')" variant="secondary">Quay lại danh sách</x-admin.button>
        <x-admin.button :href="route('admin.stock-conversions.create')" variant="primary">Tạo phiếu mới</x-admin.button>
    </x-slot:actions>

    <div class="row g-3">
        <div class="col-lg-8">
            <x-admin.card title="Chi tiết dòng chuyển đổi">
                <x-admin.table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Sản phẩm / Biến thể</th>
                            <th>Lô hàng</th>
                            <th>Xuất nguồn (CONVERT_OUT)</th>
                            <th>Nhập đích (CONVERT_IN)</th>
                            <th class="text-end">ĐV cơ sở</th>
                            <th class="text-end">Giá vốn chuyển</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($conversion->items as $item)
                            <tr>
                                <td>{{ $item->lineNo }}</td>
                                <td>
                                    <div class="fw-semibold">{{ $item->productName ?? 'Biến thể #'.$item->productVariantId }}</div>
                                    @if ($item->variantName)
                                        <div class="small text-secondary">{{ $item->variantName }}</div>
                                    @endif
                                </td>
                                <td class="small">
                                    <code>{{ $item->batchCode }}</code>
                                    @if ($item->expiresOn)
                                        <div class="text-secondary">HSD: {{ $item->expiresOn }}</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge bg-orange-lt">-{{ number_format($item->sourceQuantity) }} {{ $item->sourceUnitName }}</span>
                                    <div class="small text-secondary">Hệ số x{{ $item->sourceConversionFactor }}</div>
                                </td>
                                <td>
                                    <span class="badge bg-teal-lt">+{{ number_format($item->targetQuantity) }} {{ $item->targetUnitName }}</span>
                                    <div class="small text-secondary">Hệ số x{{ $item->targetConversionFactor }}</div>
                                </td>
                                <td class="text-end">{{ number_format($item->basisQuantity) }}</td>
                                <td class="text-end fw-semibold text-nowrap">{{ number_format((float) $item->costAmount, 0, ',', '.') }} ₫</td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-admin.table>
            </x-admin.card>
        </div>

        <div class="col-lg-4">
            <x-admin.card title="Thông tin chứng từ">
                <dl class="row mb-0 small">
                    <dt class="col-5 text-secondary">Mã phiếu</dt>
                    <dd class="col-7"><code>{{ $conversion->code }}</code></dd>

                    <dt class="col-5 text-secondary">Trạng thái</dt>
                    <dd class="col-7">
                        @if ($conversion->reversesConversionId !== null)
                            <span class="badge bg-purple-lt">Phiếu hủy ngược</span>
                        @elseif ($conversion->reversedByConversionId !== null)
                            <span class="badge bg-red-lt">Đã bị hủy ngược</span>
                        @else
                            <span class="badge bg-green-lt">Đã ghi sổ (Append-only)</span>
                        @endif
                    </dd>

                    <dt class="col-5 text-secondary">Thời gian</dt>
                    <dd class="col-7">{{ $conversion->convertedAt }}</dd>

                    <dt class="col-5 text-secondary">Người thực hiện</dt>
                    <dd class="col-7">{{ $conversion->createdByAdminName ?? '#'.$conversion->createdByAdminId }}</dd>

                    <dt class="col-5 text-secondary">Tổng giá vốn chuyển</dt>
                    <dd class="col-7 fw-semibold">{{ number_format((float) $conversion->totalCostMoved, 0, ',', '.') }} ₫</dd>

                    <dt class="col-5 text-secondary">Lý do</dt>
                    <dd class="col-7">{{ $conversion->reason }}</dd>

                    @if ($conversion->note)
                        <dt class="col-5 text-secondary">Ghi chú</dt>
                        <dd class="col-7">{{ $conversion->note }}</dd>
                    @endif

                    @if ($conversion->reversesConversionId !== null)
                        <dt class="col-5 text-secondary">Hủy cho phiếu</dt>
                        <dd class="col-7">
                            <a href="{{ route('admin.stock-conversions.show', $conversion->reversesConversionId) }}">
                                <code>{{ $conversion->reversesConversionCode }}</code>
                            </a>
                        </dd>
                    @endif

                    @if ($conversion->reversedByConversionId !== null)
                        <dt class="col-5 text-secondary">Phiếu hủy ngược</dt>
                        <dd class="col-7">
                            <a href="{{ route('admin.stock-conversions.show', $conversion->reversedByConversionId) }}">
                                <code>{{ $conversion->reversedByConversionCode }}</code>
                            </a>
                        </dd>
                    @endif
                </dl>
            </x-admin.card>

            @if ($conversion->canReverse)
                <x-admin.card title="Hủy ngược phiếu chuyển đổi" class="mt-3">
                    <p class="small text-secondary mb-3">
                        Phiếu gốc không được xóa/sửa. Thao tác này sẽ tạo một <strong>phiếu hủy ngược</strong> để hoàn trả chính xác số lượng và giá vốn gốc về đơn vị nguồn.
                    </p>
                    <form method="post" action="{{ route('admin.stock-conversions.reverse', $conversion->id) }}" onsubmit="return confirm('Xác nhận hủy ngược phiếu {{ $conversion->code }}?');">
                        @csrf
                        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $reverseIdempotencyKey) }}">
                        <x-admin.input name="reason" label="Lý do hủy ngược" placeholder="VD: Nhập nhầm số lượng thùng cần tách" required />
                        <x-admin.button type="submit" variant="danger" class="w-100">Tạo phiếu hủy ngược</x-admin.button>
                    </form>
                </x-admin.card>
            @elseif ($conversion->reversesConversionId === null && $conversion->reversedByConversionId === null)
                <x-admin.card title="Hủy ngược không khả dụng" class="mt-3">
                    <p class="small text-secondary mb-0">
                        Không thể hủy ngược phiếu này vì số dư đơn vị đích đã phát sinh giao dịch kho tiếp theo (bán hàng, giữ hàng, điều chỉnh hoặc chuyển đổi khác).
                    </p>
                </x-admin.card>
            @endif
        </div>
    </div>
</x-layouts.admin>
