<x-layouts.admin title="Đơn hàng" :breadcrumbs="[['label' => 'Bán hàng'], ['label' => 'Đơn hàng']]">
    <x-admin.card>
        <form method="GET" action="{{ route('admin.orders.index') }}" class="row g-2 mb-3">
            <div class="col-md-3">
                <input type="text" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Mã đơn, tên khách, SĐT...">
            </div>
            <div class="col-md-2">
                <select name="channel" class="form-select">
                    <option value="">Tất cả kênh</option>
                    @foreach ($channels as $ch)
                        <option value="{{ $ch->value }}" @selected($filters['channel'] === $ch->value)>{{ $ch->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select">
                    <option value="">Tất cả trạng thái</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st->value }}" @selected($filters['status'] === $st->value)>{{ $st->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <select name="payment_status" class="form-select">
                    <option value="">Trạng thái thanh toán</option>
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
                    <th>Kênh</th>
                    <th>Khách hàng</th>
                    <th>Tổng tiền</th>
                    <th>Đã thu</th>
                    <th>Trạng thái đơn</th>
                    <th>Thanh toán</th>
                    <th>Công nợ</th>
                    <th class="text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($orders as $order)
                    <tr>
                        <td><code>{{ $order->code }}</code></td>
                        <td><span class="badge bg-azure-lt">{{ $order->channel->value }}</span></td>
                        <td>
                            <div class="fw-semibold">{{ $order->customerName }}</div>
                            @if ($order->customerPhone)
                                <div class="small text-secondary">{{ $order->customerPhone }}</div>
                            @endif
                        </td>
                        <td class="fw-bold">@money($order->grandTotal)</td>
                        <td>@money($order->paidAmount)</td>
                        <td><span class="badge bg-{{ $order->status->badgeVariant() }}-lt">{{ $order->status->label() }}</span></td>
                        <td><span class="badge bg-{{ $order->paymentStatus->badgeVariant() }}-lt">{{ $order->paymentStatus->label() }}</span></td>
                        <td><span class="small">{{ $order->debtStatus->label() }}</span></td>
                        <td class="text-end">
                            <x-admin.button :href="route('admin.orders.show', $order->id)" variant="outline" size="sm">Chi tiết</x-admin.button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-secondary py-4">Chưa có đơn hàng nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
