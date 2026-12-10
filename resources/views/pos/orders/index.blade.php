<x-layouts.admin title="Lịch sử đơn hàng POS" :breadcrumbs="[['label' => 'Bán hàng'], ['label' => 'POS', 'url' => route('pos.index')], ['label' => 'Lịch sử đơn']]">
    <x-slot:actions>
        <x-admin.button :href="route('pos.index')" variant="primary" icon="ti-device-desktop">Mở màn hình POS</x-admin.button>
    </x-slot:actions>

    <x-admin.card>
        <form method="GET" action="{{ route('pos.orders.index') }}" class="row g-2 mb-3">
            <div class="col-md-3">
                <input type="text" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Mã đơn, tên khách, SĐT...">
            </div>
            <div class="col-md-2">
                <input type="date" name="date_from" value="{{ $filters['date_from'] }}" class="form-control">
            </div>
            <div class="col-md-2">
                <input type="date" name="date_to" value="{{ $filters['date_to'] }}" class="form-control">
            </div>
            <div class="col-md-3">
                <select name="payment_status" class="form-select">
                    <option value="">Tất cả trạng thái TT</option>
                    @foreach ($paymentStatuses as $ps)
                        <option value="{{ $ps->value }}" @selected($filters['payment_status'] === $ps->value)>{{ $ps->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <x-admin.button type="submit" variant="primary" class="w-100">Lọc</x-admin.button>
            </div>
        </form>

        <x-admin.table>
            <thead>
                <tr>
                    <th>Mã đơn</th>
                    <th>Thời gian</th>
                    <th>Khách hàng</th>
                    <th>Tổng tiền</th>
                    <th>Đã thu</th>
                    <th>Thanh toán</th>
                    <th>Trạng thái</th>
                    <th class="text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($orders as $order)
                    <tr>
                        <td><code>{{ $order->code }}</code></td>
                        <td class="small">@datetime($order->orderedAt)</td>
                        <td>
                            <div class="fw-semibold">{{ $order->customerName }}</div>
                            @if ($order->customerPhone)
                                <div class="small text-secondary">{{ $order->customerPhone }}</div>
                            @endif
                        </td>
                        <td class="fw-bold">@money($order->grandTotal)</td>
                        <td>@money($order->paidAmount)</td>
                        <td><span class="badge bg-{{ $order->paymentStatus->badgeVariant() }}-lt">{{ $order->paymentStatus->label() }}</span></td>
                        <td><span class="badge bg-{{ $order->status->badgeVariant() }}-lt">{{ $order->status->label() }}</span></td>
                        <td class="text-end">
                            <x-admin.button :href="route('pos.orders.receipt', $order->id)" target="_blank" variant="outline" size="sm" icon="ti-printer">In</x-admin.button>
                            <x-admin.button :href="route('pos.orders.show', $order->id)" variant="outline" size="sm">Chi tiết</x-admin.button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-secondary py-4">Chưa có đơn POS nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
