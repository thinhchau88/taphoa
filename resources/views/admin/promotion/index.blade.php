@php
    $canManage = auth('admin')->user()?->can('promotion.manage');
    $now = $time->now();
@endphp
<x-layouts.admin title="Khuyến mãi" :breadcrumbs="[['label' => 'Bán hàng'], ['label' => 'Khuyến mãi']]">
    <x-slot:actions>
        @if ($canManage)
            <x-admin.button :href="route('admin.promotions.create')" variant="primary" icon="ti-plus">Thêm khuyến mãi</x-admin.button>
        @endif
    </x-slot:actions>

    <x-admin.card>
        <form method="get" class="row g-2 mb-3">
            <div class="col-md-5"><input type="text" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Tìm theo mã hoặc tên"></div>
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
                    <th>Mã</th>
                    <th>Tên</th>
                    <th>Phạm vi</th>
                    <th>Giảm</th>
                    <th>Đơn tối thiểu</th>
                    <th>Thời gian</th>
                    <th>Lượt dùng</th>
                    <th>Trạng thái</th>
                    <th class="text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($promotions as $p)
                    @php
                        if (! $p->isActive) { [$badge, $label] = ['bg-red-lt', 'Đã tắt']; }
                        elseif ($p->startsAt !== null && $p->startsAt->gt($now)) { [$badge, $label] = ['bg-blue-lt', 'Chưa bắt đầu']; }
                        elseif ($p->endsAt !== null && $p->endsAt->lt($now)) { [$badge, $label] = ['bg-secondary-lt', 'Hết hạn']; }
                        elseif ($p->usageLimitTotal !== null && $p->usedCount >= $p->usageLimitTotal) { [$badge, $label] = ['bg-orange-lt', 'Hết lượt']; }
                        else { [$badge, $label] = ['bg-green-lt', 'Đang chạy']; }
                    @endphp
                    <tr>
                        <td><code>{{ $p->code }}</code></td>
                        <td class="fw-semibold">{{ $p->name }}</td>
                        <td>{{ $p->scope->label() }}</td>
                        <td>{{ $p->discountType === 'PERCENT' ? rtrim(rtrim($p->discountValue, '0'), '.').'%' : number_format((float) $p->discountValue, 0, ',', '.').' ₫' }}</td>
                        <td>{{ number_format((float) $p->minOrderAmount, 0, ',', '.') }} ₫</td>
                        <td class="small">
                            {{ $p->startsAt ? $time->formatDateTime($p->startsAt) : '—' }}<br>
                            {{ $p->endsAt ? $time->formatDateTime($p->endsAt) : 'Không giới hạn' }}
                        </td>
                        <td>{{ $p->usedCount }} / {{ $p->usageLimitTotal ?? '∞' }}</td>
                        <td><span class="badge {{ $badge }}">{{ $label }}</span></td>
                        <td class="text-end">
                            @if ($canManage)
                                <x-admin.button :href="route('admin.promotions.edit', $p->id)" variant="outline" size="sm">Sửa</x-admin.button>
                                <form method="post" action="{{ route('admin.promotions.toggle', $p->id) }}" class="d-inline">
                                    @csrf
                                    <x-admin.button type="submit" variant="secondary" size="sm">{{ $p->isActive ? 'Tắt' : 'Bật' }}</x-admin.button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-secondary py-4">Chưa có khuyến mãi nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
