<x-layouts.admin title="Nhật ký thông báo" :breadcrumbs="[['label' => 'Hệ thống'], ['label' => 'Nhật ký thông báo']]">
    <x-admin.card title="Bộ lọc">
        <form method="get" action="{{ route('admin.notifications.index') }}" class="row g-2 align-items-end">
            <div class="col-md-2">
                <x-admin.select name="type" label="Loại" placeholder="Tất cả" :value="$filters['type'] ?? null"
                    :options="collect($types)->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()" />
            </div>
            <div class="col-md-2">
                <x-admin.select name="channel" label="Kênh" placeholder="Tất cả" :value="$filters['channel'] ?? null"
                    :options="collect($channels)->mapWithKeys(fn ($c) => [$c->value => $c->value])->all()" />
            </div>
            <div class="col-md-2">
                <x-admin.select name="status" label="Trạng thái" placeholder="Tất cả" :value="$filters['status'] ?? null"
                    :options="collect($statuses)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" />
            </div>
            <div class="col-md-2"><x-admin.input name="order" label="Mã đơn" :value="$filters['order'] ?? null" /></div>
            <div class="col-md-2"><x-admin.input name="q" label="Người nhận" :value="$filters['q'] ?? null" /></div>
            <div class="col-md-2 mb-3"><x-admin.button type="submit" variant="primary">Lọc</x-admin.button></div>
        </form>
    </x-admin.card>

    <x-admin.card title="Thông báo đã gửi" class="mt-3">
        <x-admin.table>
            <thead>
                <tr>
                    <th>Thời gian</th><th>Loại</th><th>Kênh</th><th>Nhà cung cấp</th><th>Người nhận</th>
                    <th>Đơn hàng</th><th>Trạng thái</th><th class="text-end">Lần thử lại</th><th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td class="small">{{ app(\App\Shared\Support\BusinessTime::class)->formatDateTime($log->created_at, 'd/m/Y H:i') }}</td>
                        <td>{{ $log->type->label() }}</td>
                        <td>{{ $log->channel->value }}</td>
                        <td class="small text-secondary">{{ $log->provider }}</td>
                        <td class="small">{{ $log->recipient ?? '—' }}</td>
                        <td>
                            @if ($log->order_id && isset($orderCodes[$log->order_id]))
                                <code>{{ $orderCodes[$log->order_id] }}</code>
                            @else — @endif
                        </td>
                        <td><span class="badge {{ $log->status->badge() }}">{{ $log->status->label() }}</span></td>
                        <td class="text-end">{{ $log->retry_count }}</td>
                        <td class="text-end"><x-admin.button :href="route('admin.notifications.show', $log->id)" variant="outline" size="sm">Chi tiết</x-admin.button></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-secondary">Chưa có thông báo nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
        <div class="mt-3">{{ $logs->links() }}</div>
    </x-admin.card>
</x-layouts.admin>
