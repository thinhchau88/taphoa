<x-layouts.admin title="Thanh toán & Hoàn tiền" :breadcrumbs="[['label' => 'Bán hàng'], ['label' => 'Thanh toán']]">
    <x-admin.card title="Danh sách giao dịch thanh toán" class="mb-3">
        <form method="GET" action="{{ route('admin.payments.index') }}" class="row g-2 mb-3">
            <div class="col-md-4">
                <input type="text" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Mã phiếu, mã tham chiếu...">
            </div>
            <div class="col-md-3">
                <select name="purpose" class="form-select">
                    <option value="">Tất cả mục đích</option>
                    @foreach ($purposes as $p)
                        <option value="{{ $p->value }}" @selected($filters['purpose'] === $p->value)>{{ $p->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select">
                    <option value="">Tất cả trạng thái</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st->value }}" @selected($filters['status'] === $st->value)>{{ $st->label() }}</option>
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
                    <th>Mã phiếu</th>
                    <th>Chiều</th>
                    <th>Mục đích</th>
                    <th>Phương thức</th>
                    <th>Số tiền</th>
                    <th>Trạng thái</th>
                    <th>Tham chiếu</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($payments as $p)
                    <tr>
                        <td><code>{{ $p->code }}</code></td>
                        <td><span class="badge bg-secondary-lt">{{ $p->direction->value }}</span></td>
                        <td>{{ $p->purpose->label() }}</td>
                        <td>{{ $p->paymentMethodCode }}</td>
                        <td class="fw-bold">@money($p->amount)</td>
                        <td><span class="badge bg-{{ $p->status->badgeVariant() }}-lt">{{ $p->status->label() }}</span></td>
                        <td class="small">{{ $p->referenceNo ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-secondary py-4">Chưa có giao dịch thanh toán nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>

    <x-admin.card title="Yêu cầu hoàn tiền">
        <x-admin.table>
            <thead>
                <tr>
                    <th>Mã hoàn</th>
                    <th>Đơn hàng</th>
                    <th>Lý do</th>
                    <th>Cần hoàn</th>
                    <th>Đã hoàn</th>
                    <th>Trạng thái</th>
                    <th class="text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($refunds as $r)
                    <tr>
                        <td><code>{{ $r->code }}</code></td>
                        <td><a href="{{ route('admin.orders.show', $r->orderId) }}">#{{ $r->orderId }}</a></td>
                        <td>{{ $r->reason ?? $r->reasonType->value }}</td>
                        <td class="fw-bold">@money($r->amount)</td>
                        <td>@money($r->refundedAmount)</td>
                        <td>{{ $r->status->label() }}</td>
                        <td class="text-end">
                            @if ($r->status->value === 'PENDING' && auth('admin')->user()?->can('payment.refund'))
                                <form method="POST" action="{{ route('admin.refunds.payout', $r->id) }}" class="d-inline-flex gap-1">
                                    @csrf
                                    <input type="hidden" name="method_code" value="CASH">
                                    <input type="hidden" name="amount" value="{{ (int) $r->amount - (int) $r->refundedAmount }}">
                                    <x-admin.button type="submit" variant="primary" size="sm">Chi hoàn tiền mặt</x-admin.button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-secondary py-3">Không có yêu cầu hoàn tiền.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
