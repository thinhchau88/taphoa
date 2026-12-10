<?php

declare(strict_types=1);

namespace App\Modules\Order\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Order\Contracts\OrderDirectory;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Order\Enums\OrderPaymentStatus;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\Sales\Contracts\SaleCheckout;
use App\Shared\Audit\AuditLogger;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class OrderController extends Controller
{
    public function __construct(
        private readonly OrderDirectory $orders,
        private readonly SaleCheckout $sales,
        private readonly PaymentProcessor $payments,
    ) {}

    public function index(Request $request): View
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'channel' => ['nullable', Rule::in(array_map(fn (OrderChannel $c): string => $c->value, OrderChannel::cases()))],
            'status' => ['nullable', Rule::in(array_map(fn (OrderStatus $c): string => $c->value, OrderStatus::cases()))],
            'payment_status' => ['nullable', Rule::in(array_map(fn (OrderPaymentStatus $c): string => $c->value, OrderPaymentStatus::cases()))],
        ]);

        $filters = [
            'q' => $request->string('q')->toString() ?: null,
            'channel' => $request->string('channel')->toString() ?: null,
            'status' => $request->string('status')->toString() ?: null,
            'payment_status' => $request->string('payment_status')->toString() ?: null,
            'from' => $request->string('from')->toString() ?: null,
            'to' => $request->string('to')->toString() ?: null,
        ];

        return view('admin.order.index', [
            'orders' => $this->orders->paginate($filters, 20),
            'filters' => $filters,
            'channels' => OrderChannel::cases(),
            'statuses' => OrderStatus::cases(),
            'paymentStatuses' => OrderPaymentStatus::cases(),
        ]);
    }

    public function show(int $orderId): View
    {
        $order = $this->orders->find($orderId);
        abort_if($order === null, 404);

        return view('admin.order.show', [
            'order' => $order,
            'orderPayments' => $this->payments->listPayments(['order_id' => $order->id]),
            'orderRefunds' => $this->payments->listRefunds(['order_id' => $order->id]),
            'allowedTransitions' => array_filter(
                $order->status->allowedNext(),
                fn (OrderStatus $s): bool => $s !== OrderStatus::CANCELLED,
            ),
        ]);
    }

    public function transition(Request $request, int $orderId): RedirectResponse
    {
        $data = $request->validate([
            'to_status' => ['required', 'string'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $toStatus = OrderStatus::from($data['to_status']);
        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        $this->sales->transitionOrder(
            orderId: $orderId,
            toStatus: $toStatus,
            actorAdminId: $admin->adminId(),
            actorName: $admin->adminName(),
            note: $data['note'] ?? null,
        );

        return redirect()
            ->route('admin.orders.show', $orderId)
            ->with('status', "Đã cập nhật trạng thái đơn hàng sang {$toStatus->label()}.");
    }

    public function cancel(Request $request, int $orderId): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        $this->sales->cancelOrder(
            orderId: $orderId,
            reason: $data['reason'],
            actorType: AuditLogger::ACTOR_ADMIN,
            actorId: $admin->adminId(),
            actorName: $admin->adminName(),
        );

        return redirect()
            ->route('admin.orders.show', $orderId)
            ->with('status', 'Đã hủy đơn hàng.');
    }
}
