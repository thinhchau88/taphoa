<x-layouts.admin title="Đơn hàng" :breadcrumbs="[['label' => 'Bán hàng'], ['label' => 'Đơn hàng']]">
    <x-admin.card>
        @php
            $tabQuery = fn (array $extra) => array_filter(array_merge(request()->except(['page', 'channel', 'status']), $extra));
            $isCancelledView = $filters['status'] === 'CANCELLED';
            $tabs = [
                ['label' => 'Tất cả', 'params' => [], 'active' => ! $filters['channel'] && ! $isCancelledView],
                ['label' => 'Online', 'params' => ['channel' => 'ONLINE'], 'active' => $filters['channel'] === 'ONLINE' && ! $isCancelledView],
                ['label' => 'POS', 'params' => ['channel' => 'POS'], 'active' => $filters['channel'] === 'POS' && ! $isCancelledView],
                ['label' => 'Đơn đã hủy', 'params' => ['status' => 'CANCELLED'], 'active' => $isCancelledView],
            ];
        @endphp
        <ul class="nav nav-tabs mb-3">
            @foreach ($tabs as $tab)
                <li class="nav-item">
                    <a class="nav-link {{ $tab['active'] ? 'active' : '' }}" href="{{ route('admin.orders.index', $tabQuery($tab['params'])) }}">{{ $tab['label'] }}</a>
                </li>
            @endforeach
        </ul>

        <form method="GET" action="{{ route('admin.orders.index') }}" class="row g-2 mb-3">
            <div class="col-md-3">
                <input type="text" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Mã đơn, tên khách, SĐT...">
            </div>
            <div class="col-md-2">
                <select name="channel" class="form-select">
                    <option value="">Tất cả nguồn</option>
                    @foreach ($channels as $ch)
                        <option value="{{ $ch->value }}" @selected($filters['channel'] === $ch->value)>{{ $ch->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select">
                    <option value="">Mọi trạng thái</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st->value }}" @selected($filters['status'] === $st->value)>{{ $st->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="payment_status" class="form-select">
                    <option value="">Thanh toán</option>
                    @foreach ($paymentStatuses as $ps)
                        <option value="{{ $ps->value }}" @selected($filters['payment_status'] === $ps->value)>{{ $ps->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <div class="input-group">
                    <input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" title="Từ ngày">
                    <input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" title="Đến ngày">
                </div>
            </div>
            <div class="col-12">
                <x-admin.button type="submit" variant="primary">Lọc</x-admin.button>
                <a href="{{ route('admin.orders.index') }}" class="btn btn-link">Xóa lọc</a>
            </div>
        </form>

        <x-admin.table>
            <thead>
                <tr>
                    <th>Mã đơn</th>
                    <th>Thời gian</th>
                    <th>Kênh</th>
                    <th>Khách hàng</th>
                    <th>Tổng tiền</th>
                    <th>Đã thu</th>
                    <th>Trạng thái đơn</th>
                    <th>Thanh toán</th>
                    <th>Công nợ</th>
                    @if ($isCancelledView)
                        <th>Lý do hủy</th>
                        <th>Người hủy</th>
                    @endif
                    <th class="text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($orders as $order)
                    <tr>
                        <td><code>{{ $order->code }}</code></td>
                        <td class="small text-secondary">@datetime($order->orderedAt)</td>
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
                        @if ($isCancelledView)
                            @php $cancelEntry = collect($order->statusHistories)->last(fn ($h) => $h->toStatus === 'CANCELLED'); @endphp
                            <td class="small">{{ $order->cancellationReason ?? '—' }}</td>
                            <td class="small">{{ $cancelEntry?->actorName ?? $cancelEntry?->actorType ?? '—' }} <span class="text-secondary">@datetime($order->cancelledAt)</span></td>
                        @endif
                        <td class="text-end">
                            <x-admin.button :href="route('admin.orders.show', $order->id)" variant="outline" size="sm">Chi tiết</x-admin.button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $isCancelledView ? 12 : 10 }}" class="text-center text-secondary py-4">Chưa có đơn hàng nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
        <div class="mt-3">{{ $orders->links('pagination::bootstrap-5') }}</div>
    </x-admin.card>
</x-layouts.admin>
