<x-layouts.admin :title="'Khách hàng: '.$customer->name" :breadcrumbs="[['label' => 'Khách hàng', 'url' => route('admin.customers.index')], ['label' => $customer->code]]">
    <div class="row row-cards">
        <div class="col-md-5">
            <x-admin.card title="Thông tin khách hàng">
                <dl class="row mb-3">
                    <dt class="col-5 text-secondary">Mã KH</dt>
                    <dd class="col-7"><code>{{ $customer->code }}</code></dd>
                    <dt class="col-5 text-secondary">Họ tên</dt>
                    <dd class="col-7 fw-semibold">{{ $customer->name }}</dd>
                    <dt class="col-5 text-secondary">Số điện thoại</dt>
                    <dd class="col-7">{{ $customer->phone ?? '—' }}</dd>
                    <dt class="col-5 text-secondary">Email</dt>
                    <dd class="col-7">{{ $customer->email ?? '—' }}</dd>
                    <dt class="col-5 text-secondary">Nhóm hiện tại</dt>
                    <dd class="col-7"><span class="badge bg-teal-lt">{{ $customer->customerGroupName }}</span></dd>
                    <dt class="col-5 text-secondary">Trạng thái</dt>
                    <dd class="col-7">
                        <span class="badge {{ $customer->status->value === 'ACTIVE' ? 'bg-green-lt' : 'bg-red-lt' }}">
                            {{ $customer->status->label() }}
                        </span>
                    </dd>
                </dl>

                @if (! $customer->isWalkIn && (auth('admin')->user()?->can('customer.update') || auth('admin')->user()?->can('customers.manage')))
                    <form method="post" action="{{ route('admin.customers.toggle-status', $customer->id) }}">
                        @csrf
                        <x-admin.button type="submit" :variant="$customer->status->value === 'ACTIVE' ? 'danger' : 'secondary'" size="sm">
                            {{ $customer->status->value === 'ACTIVE' ? 'Khóa tài khoản' : 'Mở khóa tài khoản' }}
                        </x-admin.button>
                    </form>
                @endif
            </x-admin.card>

            @if (! $customer->isWalkIn && (auth('admin')->user()?->can('customer.change_group') || auth('admin')->user()?->can('customers.manage')))
                <x-admin.card title="Chuyển nhóm khách hàng" class="mt-3">
                    <form method="post" action="{{ route('admin.customers.change-group', $customer->id) }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label required" for="customer_group_id">Nhóm mới</label>
                            <select name="customer_group_id" id="customer_group_id" class="form-select" required>
                                @foreach ($groups as $group)
                                    <option value="{{ $group->id }}" @selected($group->id === $customer->customerGroupId)>
                                        {{ $group->name }} ({{ $group->code }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <x-admin.textarea name="reason" label="Lý do chuyển nhóm" required placeholder="Ví dụ: Đã xác minh đại lý lấy sỉ" />

                        <x-admin.button type="submit" variant="primary">Xác nhận chuyển nhóm</x-admin.button>
                    </form>
                </x-admin.card>
            @endif
        </div>

        <div class="col-md-7">
            <x-admin.card title="Thống kê đơn hàng" class="mb-3">
                <div class="row text-center">
                    <div class="col"><div class="h2 mb-0">{{ $stats->orderCount }}</div><div class="text-secondary small">Tổng đơn</div></div>
                    <div class="col"><div class="h2 mb-0">{{ $stats->completedCount }}</div><div class="text-secondary small">Hoàn tất</div></div>
                    <div class="col"><div class="h2 mb-0">{{ $stats->openCount }}</div><div class="text-secondary small">Đang xử lý</div></div>
                    <div class="col"><div class="h2 mb-0">{{ $stats->cancelledCount }}</div><div class="text-secondary small">Đã hủy</div></div>
                </div>
                <hr>
                <div class="d-flex justify-content-between">
                    <span>Tổng giá trị đã mua (đơn hoàn tất, trừ hàng trả)</span>
                    <strong>@money($stats->totalPurchased)</strong>
                </div>
                @if ($creditAccount)
                    <div class="d-flex justify-content-between mt-1">
                        <span>Công nợ hiện tại</span>
                        <strong class="text-danger">@money($creditAccount->balance)</strong>
                    </div>
                @endif
                @if ($stats->lastOrderedAt)
                    <div class="small text-secondary mt-1">Đơn gần nhất: @datetime($stats->lastOrderedAt)</div>
                @endif
            </x-admin.card>

            <x-admin.card title="Đơn hàng gần đây" class="mb-3">
                <x-admin.table>
                    <thead><tr><th>Mã đơn</th><th>Kênh</th><th>Tổng</th><th>Trạng thái</th><th>Thanh toán</th></tr></thead>
                    <tbody>
                        @forelse ($recentOrders as $o)
                            <tr>
                                <td><a href="{{ route('admin.orders.show', $o->id) }}"><code>{{ $o->code }}</code></a></td>
                                <td>{{ $o->channel->value }}</td>
                                <td>@money($o->grandTotal)</td>
                                <td><span class="badge bg-{{ $o->status->badgeVariant() }}-lt">{{ $o->status->label() }}</span></td>
                                <td><span class="badge bg-{{ $o->paymentStatus->badgeVariant() }}-lt">{{ $o->paymentStatus->label() }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-secondary py-3">Chưa có đơn hàng.</td></tr>
                        @endforelse
                    </tbody>
                </x-admin.table>
                <div class="mt-2"><a href="{{ route('admin.orders.index', ['q' => $customer->phone ?? $customer->name]) }}">Xem tất cả đơn hàng</a></div>
            </x-admin.card>

            @if ($payments !== null)
                <x-admin.card title="Lịch sử thanh toán" class="mb-3">
                    <x-admin.table>
                        <thead><tr><th>Mã phiếu</th><th>Mục đích</th><th>Phương thức</th><th class="text-end">Số tiền</th><th>Trạng thái</th><th>Ngày</th></tr></thead>
                        <tbody>
                            @forelse ($payments as $p)
                                <tr>
                                    <td><code>{{ $p->code }}</code></td>
                                    <td>{{ $p->purpose->value }}</td>
                                    <td>{{ $p->paymentMethodCode }}</td>
                                    <td class="text-end">{{ $p->direction->value === 'OUT' ? '−' : '' }}@money($p->amount)</td>
                                    <td><span class="badge bg-{{ $p->status->badgeVariant() }}-lt">{{ $p->status->label() }}</span></td>
                                    <td class="small text-secondary">@datetime($p->paidAt)</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-secondary py-3">Chưa có giao dịch.</td></tr>
                            @endforelse
                        </tbody>
                    </x-admin.table>
                </x-admin.card>
            @endif

            @if ($ledger !== null)
                <x-admin.card title="Lịch sử công nợ" class="mb-3">
                    <x-admin.table>
                        <thead><tr><th>#</th><th>Loại</th><th class="text-end">Số tiền</th><th class="text-end">Dư nợ</th><th>Ghi chú</th><th>Thời gian</th></tr></thead>
                        <tbody>
                            @forelse ($ledger as $t)
                                <tr>
                                    <td>{{ $t->sequenceNo }}</td>
                                    <td>{{ $t->type->label() }}</td>
                                    <td class="text-end">@money($t->amount)</td>
                                    <td class="text-end">@money($t->balanceAfter)</td>
                                    <td class="small">{{ $t->reason ?? '—' }}</td>
                                    <td class="small text-secondary">@datetime($t->occurredAt)</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-secondary py-3">Khách hàng chưa phát sinh công nợ.</td></tr>
                            @endforelse
                        </tbody>
                    </x-admin.table>
                    @if (auth('admin')->user()?->can('credit.view'))
                        <div class="mt-2"><a href="{{ route('admin.credit.show', $customer->id) }}">Quản lý công nợ khách hàng</a></div>
                    @endif
                </x-admin.card>
            @endif

            <x-admin.card title="Lịch sử thay đổi nhóm khách hàng">
                <x-admin.table>
                    <thead>
                        <tr>
                            <th>Thời gian</th>
                            <th>Từ nhóm</th>
                            <th>Sang nhóm</th>
                            <th>Người thực hiện</th>
                            <th>Lý do</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($histories as $history)
                            <tr>
                                <td class="small text-secondary">@datetime($history->createdAt)</td>
                                <td>{{ $history->fromGroupName ?? '—' }}</td>
                                <td class="fw-semibold">{{ $history->toGroupName }}</td>
                                <td>{{ $history->changedByAdminName ?? 'Hệ thống' }}</td>
                                <td>{{ $history->reason ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-secondary py-3">Chưa có lịch sử.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </x-admin.table>
            </x-admin.card>
        </div>
    </div>
</x-layouts.admin>
