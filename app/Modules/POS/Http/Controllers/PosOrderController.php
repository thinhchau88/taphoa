<?php

declare(strict_types=1);

namespace App\Modules\POS\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Order\Contracts\OrderDirectory;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Order\Enums\OrderPaymentStatus;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\POS\Services\PosOrderHistoryService;
use App\Modules\Sales\Contracts\SaleCheckout;
use App\Shared\Audit\AuditLogger;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PosOrderController extends Controller
{
    public function __construct(
        private readonly PosOrderHistoryService $history,
        private readonly OrderDirectory $orders,
        private readonly PaymentProcessor $payments,
        private readonly SaleCheckout $sales,
    ) {}

    public function index(Request $request): View
    {
        $filters = [
            'q' => $request->string('q')->toString() ?: null,
            'date_from' => $request->string('date_from')->toString() ?: null,
            'date_to' => $request->string('date_to')->toString() ?: null,
            'payment_status' => $request->string('payment_status')->toString() ?: null,
            'payment_method' => $request->string('payment_method')->toString() ?: null,
        ];

        return view('pos.orders.index', [
            'orders' => $this->history->listPosOrders($filters),
            'filters' => $filters,
            'paymentStatuses' => OrderPaymentStatus::cases(),
        ]);
    }

    public function show(int $orderId): View
    {
        $order = $this->orders->find($orderId);
        abort_if($order === null || $order->channel !== OrderChannel::POS, 404);

        return view('pos.orders.show', [
            'order' => $order,
            'orderPayments' => $this->payments->listPayments(['order_id' => $order->id]),
        ]);
    }

    public function receipt(Request $request, int $orderId): View
    {
        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');
        $receipt = $this->history->receiptData($orderId, $admin->adminName());
        abort_if($receipt === null, 404);

        return view('pos.orders.receipt', $receipt);
    }

    public function cancel(Request $request, int $orderId): RedirectResponse
    {
        $order = $this->orders->find($orderId);
        abort_if($order === null || $order->channel !== OrderChannel::POS, 404);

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
            ->route('pos.orders.show', $orderId)
            ->with('status', 'Đã hủy đơn hàng POS và hoàn trả tồn kho.');
    }
}
