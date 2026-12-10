<?php

declare(strict_types=1);

namespace App\Modules\Notification\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Notification\Contracts\Notifier;
use App\Modules\Notification\Enums\NotificationChannelCode;
use App\Modules\Notification\Enums\NotificationStatus;
use App\Modules\Notification\Enums\NotificationType;
use App\Modules\Notification\Models\NotificationLog;
use App\Shared\Audit\AuditLogger;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class NotificationLogController extends Controller
{
    public function __construct(
        private readonly Notifier $notifier,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'type' => ['nullable', 'in:'.implode(',', array_column(NotificationType::cases(), 'value'))],
            'channel' => ['nullable', 'in:'.implode(',', array_column(NotificationChannelCode::cases(), 'value'))],
            'status' => ['nullable', 'in:'.implode(',', array_column(NotificationStatus::cases(), 'value'))],
            'order' => ['nullable', 'string', 'max:40'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $logs = NotificationLog::query()
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filters['channel'] ?? null, fn ($q, $v) => $q->where('channel', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['q'] ?? null, fn ($q, $v) => $q->where('recipient', 'like', '%'.$v.'%'))
            ->when($filters['order'] ?? null, function ($q, string $v): void {
                $q->whereIn('order_id', DB::table('orders')->where('code', 'like', '%'.$v.'%')->select('id'));
            })
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $orderCodes = DB::table('orders')->whereIn('id', $logs->pluck('order_id')->filter()->unique())->pluck('code', 'id');

        return view('admin.notification.index', [
            'logs' => $logs,
            'orderCodes' => $orderCodes,
            'filters' => $filters,
            'types' => NotificationType::cases(),
            'channels' => NotificationChannelCode::cases(),
            'statuses' => NotificationStatus::cases(),
        ]);
    }

    public function show(int $logId): View
    {
        $log = NotificationLog::query()->findOrFail($logId);
        $orderCode = $log->order_id !== null ? DB::table('orders')->where('id', $log->order_id)->value('code') : null;

        return view('admin.notification.show', ['log' => $log, 'orderCode' => $orderCode]);
    }

    public function resend(Request $request, int $logId): RedirectResponse
    {
        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        if (! $this->notifier->resend($logId)) {
            return redirect()->route('admin.notifications.show', $logId)
                ->with('error', 'Chỉ có thể gửi lại thông báo thất bại hoặc bị bỏ qua.');
        }

        $this->audit->record(
            module: 'Notification',
            action: 'notification.resent',
            auditableType: 'NOTIFICATION_LOG',
            auditableId: $logId,
            actor: ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $admin->adminId(), 'name' => $admin->adminName()],
        );

        return redirect()->route('admin.notifications.show', $logId)->with('success', 'Đã xếp lại thông báo để gửi.');
    }
}
