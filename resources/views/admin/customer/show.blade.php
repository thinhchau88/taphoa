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
