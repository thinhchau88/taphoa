<x-layouts.admin title="Chi tiết thông báo #{{ $log->id }}" :breadcrumbs="[['label' => 'Hệ thống'], ['label' => 'Nhật ký thông báo', 'url' => route('admin.notifications.index')], ['label' => '#'.$log->id]]">
    <x-admin.card title="Thông tin">
        <dl class="row mb-0">
            <dt class="col-sm-3">Loại</dt><dd class="col-sm-9">{{ $log->type->label() }}</dd>
            <dt class="col-sm-3">Kênh / nhà cung cấp</dt><dd class="col-sm-9">{{ $log->channel->value }} / {{ $log->provider }}</dd>
            <dt class="col-sm-3">Người nhận</dt><dd class="col-sm-9">{{ $log->recipient ?? '—' }} ({{ $log->recipient_type }})</dd>
            <dt class="col-sm-3">Đơn hàng</dt><dd class="col-sm-9">{{ $orderCode ?? '—' }}</dd>
            <dt class="col-sm-3">Tiêu đề</dt><dd class="col-sm-9">{{ $log->subject ?? '—' }}</dd>
            <dt class="col-sm-3">Trạng thái</dt><dd class="col-sm-9"><span class="badge {{ $log->status->badge() }}">{{ $log->status->label() }}</span></dd>
            <dt class="col-sm-3">Số lần thử lại</dt><dd class="col-sm-9">{{ $log->retry_count }}</dd>
            <dt class="col-sm-3">Tạo lúc</dt><dd class="col-sm-9">{{ app(\App\Shared\Support\BusinessTime::class)->formatDateTime($log->created_at, 'd/m/Y H:i:s') }}</dd>
            <dt class="col-sm-3">Gửi lúc</dt><dd class="col-sm-9">{{ $log->sent_at ? app(\App\Shared\Support\BusinessTime::class)->formatDateTime($log->sent_at, 'd/m/Y H:i:s') : '—' }}</dd>
            <dt class="col-sm-3">Lỗi</dt><dd class="col-sm-9 text-danger">{{ $log->error ?? '—' }}</dd>
            <dt class="col-sm-3">Phản hồi nhà cung cấp</dt>
            <dd class="col-sm-9"><pre class="mb-0 small">{{ $log->response ? json_encode($log->response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '—' }}</pre></dd>
        </dl>
        @if (auth('admin')->user()?->can('notification.manage') && in_array($log->status->value, ['FAILED', 'SKIPPED'], true))
            <form method="post" action="{{ route('admin.notifications.resend', $log->id) }}" class="mt-3">
                @csrf
                <x-admin.button type="submit" variant="primary">Gửi lại</x-admin.button>
            </form>
        @endif
    </x-admin.card>
</x-layouts.admin>
