<x-layouts.admin title="Chuyển khoản ngân hàng" :breadcrumbs="[['label' => 'Tài chính'], ['label' => 'Chuyển khoản ngân hàng']]">
    @if (count($missingSettings) > 0)
        <div class="alert alert-warning">
            Chưa cấu hình đủ tài khoản ngân hàng nhận tiền (thiếu: {{ implode(', ', $missingSettings) }}).
            Khách sẽ không thấy lựa chọn chuyển khoản cho đến khi bổ sung tại
            @can('setting.view')
                <a href="{{ route('admin.settings.index') }}">Cài đặt → bank</a>.
            @else
                Cài đặt → bank.
            @endcan
        </div>
    @endif

    @if (session('import_errors'))
        <div class="alert alert-danger">
            <strong>Một số dòng trong tệp không được nhập:</strong>
            <ul class="mb-0">
                @foreach (session('import_errors') as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="alert alert-info">
        Khoản chuyển khoản <strong>chỉ được ghi nhận thanh toán</strong> sau khi nhân viên có quyền xác nhận đối chiếu với sao kê ngân hàng.
        Việc khách báo "đã chuyển" hoặc quay lại từ trình duyệt không làm đơn được thanh toán.
    </div>

    @can('payment.record')
        <div class="row g-3 mb-3">
            <div class="col-lg-7">
                <x-admin.card title="Ghi nhận khoản chuyển khoản đã nhận">
                    <form method="POST" action="{{ route('admin.bank-transactions.store') }}" class="row g-2">
                        @csrf
                        <div class="col-md-4">
                            <label class="form-label">Số tiền (₫)</label>
                            <input type="number" name="amount" min="1" step="1" class="form-control" value="{{ old('amount') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Thời điểm nhận</label>
                            <input type="datetime-local" name="transferred_at" class="form-control" value="{{ old('transferred_at') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Mã giao dịch ngân hàng</label>
                            <input type="text" name="bank_reference" class="form-control" maxlength="100" value="{{ old('bank_reference') }}" placeholder="Để trống = tự sinh">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Nội dung chuyển khoản</label>
                            <input type="text" name="content" class="form-control" maxlength="500" value="{{ old('content') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Người chuyển</label>
                            <input type="text" name="sender_name" class="form-control" maxlength="150" value="{{ old('sender_name') }}">
                        </div>
                        <div class="col-12">
                            <x-admin.button type="submit" variant="primary">Ghi nhận</x-admin.button>
                        </div>
                    </form>
                </x-admin.card>
            </div>
            <div class="col-lg-5">
                <x-admin.card title="Nhập sao kê (CSV)">
                    <form method="POST" action="{{ route('admin.bank-transactions.import') }}" enctype="multipart/form-data" class="d-grid gap-2">
                        @csrf
                        <input type="file" name="statement" accept=".csv,.txt" class="form-control" required>
                        <div class="text-secondary small">
                            Cột bắt buộc: mã giao dịch (<code>bank_reference</code>), ngày giờ (<code>transferred_at</code>),
                            số tiền (<code>amount</code> / ghi có), nội dung (<code>content</code>). Tối đa 1.000 dòng, 1 MB.
                            Dòng trùng mã giao dịch bị bỏ qua; dòng tiền ra không được nhập.
                        </div>
                        <div><x-admin.button type="submit" variant="primary">Nhập sao kê</x-admin.button></div>
                    </form>
                </x-admin.card>
            </div>
        </div>
    @endcan

    <x-admin.card title="Lịch sử giao dịch chuyển khoản">
        <form method="GET" action="{{ route('admin.bank-transactions.index') }}" class="row g-2 mb-3">
            <div class="col-md-3">
                <input type="text" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Mã giao dịch, nội dung, mã đơn...">
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select">
                    <option value="">Tất cả trạng thái</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st->value }}" @selected($filters['status'] === $st->value)>{{ $st->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control"></div>
            <div class="col-md-2"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control"></div>
            <div class="col-md-3"><x-admin.button type="submit" variant="primary" class="w-100">Lọc</x-admin.button></div>
        </form>

        <x-admin.table>
            <thead>
                <tr>
                    <th>Thời điểm</th>
                    <th>Mã giao dịch</th>
                    <th>Số tiền</th>
                    <th>Nội dung</th>
                    <th>Đơn hàng</th>
                    <th>Trạng thái</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($transactions as $t)
                    <tr>
                        <td class="small">@datetime($t->transferredAt)</td>
                        <td><code>{{ $t->bankReference }}</code><div class="text-secondary small">{{ $t->source === 'IMPORT' ? 'Sao kê' : 'Nhập tay' }}</div></td>
                        <td class="fw-bold">@money($t->amount)</td>
                        <td class="small">{{ $t->content }}@if ($t->senderName)<div class="text-secondary">{{ $t->senderName }}</div>@endif</td>
                        <td class="small">
                            @if ($t->matchedOrderCode)<code>{{ $t->matchedOrderCode }}</code>@else — @endif
                            @if ($t->matchNote)<div class="text-secondary">{{ $t->matchNote }}</div>@endif
                            @if ($t->rejectReason)<div class="text-danger">Lý do từ chối: {{ $t->rejectReason }}</div>@endif
                        </td>
                        <td><span class="badge bg-{{ $t->status->badgeVariant() }}-lt">{{ $t->status->label() }}</span></td>
                        <td style="min-width: 260px;">
                            @if ($t->status->isOpen())
                                @can('payment.confirm_transfer')
                                    <form method="POST" action="{{ route('admin.bank-transactions.confirm', $t->id) }}" class="d-flex gap-1 mb-1"
                                          onsubmit="return confirm('Xác nhận đã nhận đủ tiền trong sao kê ngân hàng và ghi nhận thanh toán?');">
                                        @csrf
                                        <input type="text" name="order_code" class="form-control form-control-sm" placeholder="Mã đơn (ON-...)" value="{{ $t->matchedOrderCode }}" style="max-width: 150px;">
                                        <x-admin.button type="submit" variant="primary" size="sm">Xác nhận</x-admin.button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.bank-transactions.reject', $t->id) }}" class="d-flex gap-1">
                                        @csrf
                                        <input type="text" name="reason" class="form-control form-control-sm" placeholder="Lý do từ chối" required style="max-width: 150px;">
                                        <x-admin.button type="submit" variant="secondary" size="sm">Từ chối</x-admin.button>
                                    </form>
                                @endcan
                            @elseif ($t->paymentId)
                                <span class="text-secondary small">Đã tạo phiếu thanh toán</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-secondary py-4">Chưa có giao dịch chuyển khoản nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
        <div class="mt-3">{{ $transactions->links('pagination::bootstrap-5') }}</div>
    </x-admin.card>
</x-layouts.admin>
