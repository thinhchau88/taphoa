<?php

declare(strict_types=1);

namespace App\Modules\Payment\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Payment\Contracts\BankTransactionLedger;
use App\Modules\Payment\Contracts\BankTransferInstructions;
use App\Modules\Payment\Enums\BankTransactionStatus;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class BankTransactionController extends Controller
{
    public function __construct(
        private readonly BankTransactionLedger $ledger,
        private readonly BankTransferInstructions $instructions,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:'.implode(',', array_column(BankTransactionStatus::cases(), 'value'))],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]) + ['status' => null, 'q' => null, 'from' => null, 'to' => null];

        return view('admin.bank-transaction.index', [
            'transactions' => $this->ledger->paginate($filters)->withQueryString(),
            'filters' => $filters,
            'statuses' => BankTransactionStatus::cases(),
            'missingSettings' => $this->instructions->missingSettings(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'max:100000000000'],
            'transferred_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'content' => ['required', 'string', 'max:500'],
            'bank_reference' => ['nullable', 'string', 'max:100'],
            'sender_name' => ['nullable', 'string', 'max:150'],
        ]);

        $transaction = $this->ledger->recordManual(
            amount: (string) $data['amount'],
            transferredAtDisplay: str_replace('T', ' ', $data['transferred_at']).':00',
            content: $data['content'],
            bankReference: $data['bank_reference'] ?? null,
            senderName: $data['sender_name'] ?? null,
            actorAdminId: $this->actor($request)->adminId(),
        );

        return redirect()
            ->route('admin.bank-transactions.index')
            ->with('status', 'Đã ghi nhận giao dịch '.$transaction->bankReference.' ('.$transaction->status->label().'). Cần xác nhận để ghi nhận thanh toán.');
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'statement' => ['required', 'file', 'mimes:csv,txt', 'max:1024'],
        ]);

        $result = $this->ledger->importCsv(
            (string) $request->file('statement')?->getRealPath(),
            $this->actor($request)->adminId(),
        );

        $summary = "Nhập sao kê: {$result->imported} dòng mới ({$result->suggested} có gợi ý khớp), {$result->duplicates} dòng trùng bị bỏ qua";
        if ($result->skippedOutgoing > 0) {
            $summary .= ", {$result->skippedOutgoing} dòng tiền ra bị bỏ qua";
        }
        $summary .= '. Chưa có khoản nào được ghi nhận thanh toán.';

        $redirect = redirect()->route('admin.bank-transactions.index')->with('status', $summary);

        return $result->errors === [] ? $redirect : $redirect->with('import_errors', $result->errors);
    }

    public function confirm(Request $request, int $transactionId): RedirectResponse
    {
        $data = $request->validate([
            'order_code' => ['nullable', 'string', 'max:30'],
        ]);

        $admin = $this->actor($request);
        $transaction = $this->ledger->confirm($transactionId, $data['order_code'] ?? null, $admin->adminId(), $admin->adminName());

        return redirect()
            ->route('admin.bank-transactions.index')
            ->with('status', "Đã xác nhận giao dịch {$transaction->bankReference} cho đơn {$transaction->matchedOrderCode}. {$transaction->matchNote}");
    }

    public function reject(Request $request, int $transactionId): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:300'],
        ]);

        $admin = $this->actor($request);
        $this->ledger->reject($transactionId, $data['reason'], $admin->adminId(), $admin->adminName());

        return redirect()->route('admin.bank-transactions.index')->with('status', 'Đã từ chối giao dịch.');
    }

    private function actor(Request $request): AuthorizableAdmin
    {
        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        return $admin;
    }
}
