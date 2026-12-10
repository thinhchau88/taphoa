<?php

declare(strict_types=1);

namespace App\Modules\Payment\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\Payment\Enums\PaymentPurpose;
use App\Modules\Payment\Enums\PaymentStatus;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentProcessor $payments,
    ) {}

    public function index(Request $request): View
    {
        $filters = [
            'q' => $request->string('q')->toString() ?: null,
            'purpose' => $request->string('purpose')->toString() ?: null,
            'status' => $request->string('status')->toString() ?: null,
        ];

        return view('admin.payment.index', [
            'payments' => $this->payments->listPayments($filters),
            'refunds' => $this->payments->listRefunds(),
            'filters' => $filters,
            'purposes' => PaymentPurpose::cases(),
            'statuses' => PaymentStatus::cases(),
        ]);
    }

    public function recordOrderPayment(Request $request, int $orderId): RedirectResponse
    {
        $data = $request->validate([
            'method_code' => ['required', 'string'],
            'amount' => ['required', 'numeric', 'min:1'],
            'reference_no' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        $this->payments->recordOrderPayment(
            orderId: $orderId,
            methodCode: $data['method_code'],
            amount: (string) $data['amount'],
            referenceNo: $data['reference_no'] ?? null,
            actorAdminId: $admin->adminId(),
            note: $data['note'] ?? null,
        );

        return redirect()
            ->route('admin.orders.show', $orderId)
            ->with('status', 'Đã ghi nhận thanh toán.');
    }

    public function payoutRefund(Request $request, int $refundId): RedirectResponse
    {
        $data = $request->validate([
            'method_code' => ['required', 'string'],
            'amount' => ['required', 'numeric', 'min:1'],
            'reference_no' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        $this->payments->recordRefundPayout(
            refundId: $refundId,
            methodCode: $data['method_code'],
            amount: (string) $data['amount'],
            referenceNo: $data['reference_no'] ?? null,
            actorAdminId: $admin->adminId(),
            note: $data['note'] ?? null,
        );

        return back()->with('status', 'Đã ghi nhận chi hoàn tiền.');
    }
}
