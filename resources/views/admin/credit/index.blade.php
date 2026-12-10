<x-layouts.admin title="Công nợ khách hàng" :breadcrumbs="[['label' => 'Bán hàng'], ['label' => 'Công nợ']]">
    <x-admin.card>
        <form method="GET" action="{{ route('admin.credit.index') }}" class="row g-2 mb-3">
            <div class="col-md-5">
                <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Tìm khách hàng (tên, SĐT, mã)...">
            </div>
            <div class="col-md-2">
                <x-admin.button type="submit" variant="primary">Tìm kiếm</x-admin.button>
            </div>
        </form>

        <x-admin.table>
            <thead>
                <tr>
                    <th>Mã KH</th>
                    <th>Khách hàng</th>
                    <th>Cho phép nợ</th>
                    <th>Dư nợ hiện tại</th>
                    <th class="text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($customers as $c)
                    @php($acc = $accountsByCustomer[$c->id] ?? null)
                    <tr>
                        <td><code>{{ $c->code }}</code></td>
                        <td>
                            <div class="fw-semibold">{{ $c->name }}</div>
                            <div class="small text-secondary">{{ $c->phone }}</div>
                        </td>
                        <td>
                            @if ($c->creditEnabled)
                                <span class="badge bg-green-lt">Đã bật</span>
                            @else
                                <span class="badge bg-secondary-lt">Chưa bật</span>
                            @endif
                        </td>
                        <td class="fw-bold text-danger">@money($acc ? $acc->balance : '0')</td>
                        <td class="text-end">
                            <x-admin.button :href="route('admin.credit.show', $c->id)" variant="outline" size="sm">Sổ công nợ</x-admin.button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-secondary py-4">Không có khách hàng phù hợp.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
