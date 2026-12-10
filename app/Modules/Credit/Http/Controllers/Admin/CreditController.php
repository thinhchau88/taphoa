<?php

declare(strict_types=1);

namespace App\Modules\Credit\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Credit\Contracts\CreditLedger;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class CreditController extends Controller
{
    public function __construct(
        private readonly CreditLedger $credit,
        private readonly CustomerDirectory $customers,
        private readonly CustomerAccountService $customerAccounts,
    ) {}

    public function index(Request $request): View
    {
        $search = $request->string('q')->toString() ?: null;
        $accounts = $this->credit->listAccounts();
        $accountsByCustomer = [];
        foreach ($accounts as $acc) {
            $accountsByCustomer[$acc->customerId] = $acc;
        }

        $customers = array_values(array_filter(
            $this->customers->listAll($search),
            fn ($c): bool => ! $c->isWalkIn,
        ));

        return view('admin.credit.index', [
            'customers' => $customers,
            'accountsByCustomer' => $accountsByCustomer,
            'search' => $search,
        ]);
    }

    public function show(int $customerId): View
    {
        $customer = $this->customers->find($customerId);
        abort_if($customer === null, 404);

        return view('admin.credit.show', [
            'customer' => $customer,
            'account' => $this->credit->findAccountByCustomer($customerId),
            'debts' => $this->credit->listDebtsByCustomer($customerId),
            'transactions' => $this->credit->listTransactionsByCustomer($customerId),
        ]);
    }

    public function toggleEnabled(Request $request, int $customerId): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        $this->customerAccounts->setCreditEnabled(
            customerId: $customerId,
            enabled: (bool) $data['enabled'],
            actorAdminId: $admin->adminId(),
            actorAdminName: $admin->adminName(),
        );

        return redirect()
            ->route('admin.credit.show', $customerId)
            ->with('status', 'Đã cập nhật trạng thái công nợ của khách hàng.');
    }

    public function recordRepayment(Request $request, int $customerId): RedirectResponse
    {
        $data = $request->validate([
            'method_code' => ['required', 'string'],
            'amount' => ['required', 'numeric', 'min:1'],
            'reference_no' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        $this->credit->recordRepayment(
            customerId: $customerId,
            methodCode: $data['method_code'],
            amount: (string) $data['amount'],
            referenceNo: $data['reference_no'] ?? null,
            actorAdminId: $admin->adminId(),
            actorName: $admin->adminName(),
            note: $data['note'] ?? null,
        );

        return redirect()
            ->route('admin.credit.show', $customerId)
            ->with('status', 'Đã ghi nhận thu nợ khách hàng.');
    }

    public function adjust(Request $request, int $customerId): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        $this->credit->adjust(
            customerId: $customerId,
            signedAmount: (string) $data['amount'],
            reason: $data['reason'],
            actorAdminId: $admin->adminId(),
            actorName: $admin->adminName(),
        );

        return redirect()
            ->route('admin.credit.show', $customerId)
            ->with('status', 'Đã ghi nhận điều chỉnh công nợ.');
    }

    public function reverse(Request $request, int $customerId, int $transactionId): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        $this->credit->reverse(
            transactionId: $transactionId,
            reason: $data['reason'],
            actorAdminId: $admin->adminId(),
            actorName: $admin->adminName(),
        );

        return redirect()
            ->route('admin.credit.show', $customerId)
            ->with('status', 'Đã đảo bút toán công nợ.');
    }
}
