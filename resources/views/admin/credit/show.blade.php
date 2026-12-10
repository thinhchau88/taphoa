<x-layouts.admin :title="'Công nợ: ' . $customer->name" :breadcrumbs="[['label' => 'Bán hàng'], ['label' => 'Công nợ', 'url' => route('admin.credit.index')], ['label' => $customer->name]]">
    <div class="row g-3">
        <div class="col-lg-8">
            <x-admin.card title="Các khoản nợ (Receivables)" class="mb-3">
                <x-admin.table>
                    <thead>
                        <tr>
                            <th>Nguồn</th>
                            <th>Đơn hàng</th>
                            <th>Nợ gốc</th>
                            <th>Đã trả</th>
                            <th>Còn lại</th>
                            <th>Trạng thái</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($debts as $d)
                            <tr>
                                <td>{{ $d->sourceType->value }}</td>
                                <td>
                                    @if ($d->orderId)
                                        <a href="{{ route('admin.orders.show', $d->orderId) }}">#{{ $d->orderId }}</a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td>@money($d->originalAmount)</td>
                                <td>@money($d->settledAmount)</td>
                                <td class="fw-bold">@money($d->outstandingAmount)</td>
                                <td>{{ $d->status->label() }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-secondary py-3">Chưa có khoản nợ nào.</td></tr>
                        @endforelse
                    </tbody>
                </x-admin.table>
            </x-admin.card>

            <x-admin.card title="Sổ cái công nợ (Bất biến)">
                <x-admin.table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Loại</th>
                            <th>Số tiền</th>
                            <th>Số dư sau</th>
                            <th>Lý do</th>
                            <th class="text-end">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($transactions as $tx)
                            <tr>
                                <td>{{ $tx->sequenceNo }}</td>
                                <td>{{ $tx->type->label() }}</td>
                                <td class="fw-semibold">@money($tx->amount)</td>
                                <td>@money($tx->balanceAfter)</td>
                                <td class="small">{{ $tx->reason ?? '—' }}</td>
                                <td class="text-end">
                                    @if ($tx->type->value !== 'REVERSAL' && $tx->type->value !== 'DEBIT' && auth('admin')->user()?->can('credit.reverse'))
                                        <form method="POST" action="{{ route('admin.credit.reverse', [$customer->id, $tx->id]) }}" class="d-inline-flex gap-1">
                                            @csrf
                                            <input type="text" name="reason" class="form-control form-control-sm" placeholder="Lý do đảo" required>
                                            <x-admin.button type="submit" variant="outline" size="sm">Đảo</x-admin.button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-secondary py-3">Chưa có bút toán nào.</td></tr>
                        @endforelse
                    </tbody>
                </x-admin.table>
            </x-admin.card>
        </div>

        <div class="col-lg-4">
            <x-admin.card title="Tổng quan tài khoản" class="mb-3">
                <div class="mb-2"><strong>Khách hàng:</strong> {{ $customer->name }} ({{ $customer->phone }})</div>
                <div class="mb-2"><strong>Dư nợ hiện tại:</strong> <span class="fs-4 text-danger fw-bold">@money($account ? $account->balance : '0')</span></div>
                @if (auth('admin')->user()?->can('credit.enable_customer'))
                    <form method="POST" action="{{ route('admin.credit.toggle', $customer->id) }}" class="mt-2">
                        @csrf
                        <input type="hidden" name="enabled" value="{{ $customer->creditEnabled ? '0' : '1' }}">
                        <x-admin.button type="submit" variant="{{ $customer->creditEnabled ? 'outline' : 'primary' }}" class="w-100">
                            {{ $customer->creditEnabled ? 'Tắt quyền mua nợ' : 'Bật quyền mua nợ' }}
                        </x-admin.button>
                    </form>
                @endif
            </x-admin.card>

            @if (auth('admin')->user()?->can('credit.record_payment') && $account && (float) $account->balance > 0)
                <x-admin.card title="Thu nợ khách hàng" class="mb-3">
                    <form method="POST" action="{{ route('admin.credit.repayment', $customer->id) }}">
                        @csrf
                        <div class="mb-2">
                            <select name="method_code" class="form-select">
                                <option value="CASH">Tiền mặt</option>
                                <option value="BANK_TRANSFER">Chuyển khoản</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <input type="number" name="amount" step="1" min="1" max="{{ (int) $account->balance }}" value="{{ (int) $account->balance }}" class="form-control" required>
                        </div>
                        <div class="mb-2">
                            <input type="text" name="reference_no" class="form-control" placeholder="Mã tham chiếu (nếu có)">
                        </div>
                        <div class="mb-2">
                            <input type="text" name="note" class="form-control" placeholder="Ghi chú thu nợ">
                        </div>
                        <x-admin.button type="submit" variant="success" class="w-100">Ghi nhận thu nợ</x-admin.button>
                    </form>
                </x-admin.card>
            @endif

            @if (auth('admin')->user()?->can('credit.adjust'))
                <x-admin.card title="Điều chỉnh công nợ">
                    <form method="POST" action="{{ route('admin.credit.adjust', $customer->id) }}">
                        @csrf
                        <div class="mb-2">
                            <input type="number" name="amount" step="1" class="form-control" placeholder="Số tiền (+/-)" required>
                        </div>
                        <div class="mb-2">
                            <input type="text" name="reason" class="form-control" placeholder="Lý do điều chỉnh..." required>
                        </div>
                        <x-admin.button type="submit" variant="primary" class="w-100">Ghi điều chỉnh</x-admin.button>
                    </form>
                </x-admin.card>
            @endif
        </div>
    </div>
</x-layouts.admin>
