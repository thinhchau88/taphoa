@php
    $now = $time->now();
@endphp
<x-layouts.admin title="Giảm giá sản phẩm" :breadcrumbs="[['label' => 'Bán hàng'], ['label' => 'Giảm giá sản phẩm']]">
    <x-slot:actions>
        <x-admin.button :href="route('admin.product-discounts.create')" variant="primary" icon="ti-plus">Thêm giảm giá sản phẩm</x-admin.button>
    </x-slot:actions>

    <x-admin.card>
        <form method="get" class="row g-2 mb-3">
            <div class="col-md-5">
                <input type="text" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Tìm theo tên sản phẩm">
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select">
                    <option value="">Mọi trạng thái</option>
                    @foreach (['active' => 'Đang chạy', 'scheduled' => 'Chưa bắt đầu', 'expired' => 'Đã hết hạn', 'inactive' => 'Đã tắt'] as $value => $label)
                        <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto"><x-admin.button type="submit" variant="outline">Lọc</x-admin.button></div>
        </form>

        <x-admin.table>
            <thead>
                <tr>
                    <th>Sản phẩm</th>
                    <th>Phạm vi đơn vị</th>
                    <th>Mức giảm</th>
                    <th>Thời gian áp dụng</th>
                    <th>Trạng thái</th>
                    <th class="text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($discounts as $d)
                    @php
                        if (! $d->isActive) { [$badge, $label] = ['bg-red-lt', 'Đã tắt']; }
                        elseif ($d->startsAt !== null && $d->startsAt->gt($now)) { [$badge, $label] = ['bg-blue-lt', 'Chưa bắt đầu']; }
                        elseif ($d->endsAt !== null && $d->endsAt->lt($now)) { [$badge, $label] = ['bg-secondary-lt', 'Hết hạn']; }
                        else { [$badge, $label] = ['bg-green-lt', 'Đang chạy']; }
                    @endphp
                    <tr>
                        <td class="fw-semibold">{{ $d->productName }}</td>
                        <td>
                            @if ($d->unitLabel !== null)
                                <span class="badge bg-teal-lt">{{ $d->unitLabel }}</span>
                            @else
                                <span class="text-secondary">Tất cả đơn vị bán</span>
                            @endif
                        </td>
                        <td class="fw-semibold text-danger">
                            {{ $d->discountType->value === 'PERCENT' ? '-'.rtrim(rtrim($d->discountValue, '0'), '.').'%' : '-'.number_format((float) $d->discountValue, 0, ',', '.').' ₫' }}
                        </td>
                        <td class="small">
                            {{ $d->startsAt ? $time->formatDateTime($d->startsAt) : 'Ngay lập tức' }}<br>
                            {{ $d->endsAt ? $time->formatDateTime($d->endsAt) : 'Không giới hạn' }}
                        </td>
                        <td><span class="badge {{ $badge }}">{{ $label }}</span></td>
                        <td class="text-end text-nowrap">
                            <x-admin.button :href="route('admin.product-discounts.edit', $d->id)" variant="outline" size="sm">Sửa</x-admin.button>
                            <form method="post" action="{{ route('admin.product-discounts.toggle', $d->id) }}" class="d-inline">
                                @csrf
                                <x-admin.button type="submit" variant="secondary" size="sm">{{ $d->isActive ? 'Tắt' : 'Bật' }}</x-admin.button>
                            </form>
                            <form method="post" action="{{ route('admin.product-discounts.destroy', $d->id) }}" class="d-inline" onsubmit="return confirm('Xóa cấu hình giảm giá này?');">
                                @csrf
                                @method('DELETE')
                                <x-admin.button type="submit" variant="danger" size="sm">Xóa</x-admin.button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">Chưa có chương trình giảm giá sản phẩm nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
