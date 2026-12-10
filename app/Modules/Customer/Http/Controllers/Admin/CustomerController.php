<?php

declare(strict_types=1);

namespace App\Modules\Customer\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Credit\Contracts\CreditLedger;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Customer\Enums\CustomerStatus;
use App\Modules\Customer\Http\Requests\ChangeCustomerGroupRequest;
use App\Modules\Customer\Models\Customer;
use App\Modules\Order\Contracts\OrderDirectory;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class CustomerController extends Controller
{
    public function __construct(
        private readonly CustomerDirectory $directory,
        private readonly CustomerAccountService $accounts,
        private readonly OrderDirectory $orders,
        private readonly PaymentProcessor $payments,
        private readonly CreditLedger $credit,
    ) {}

    public function index(Request $request): View
    {
        $request->validate([
            'group_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_map(fn (CustomerStatus $s): string => $s->value, CustomerStatus::cases()))],
        ]);

        $search = $request->string('q')->toString();
        $filters = [
            'q' => $search !== '' ? $search : null,
            'group_id' => $request->integer('group_id') ?: null,
            'status' => $request->string('status')->toString() ?: null,
            'address_customer_ids' => $search !== '' ? $this->orders->customerIdsByDeliveryAddress($search) : [],
        ];

        return view('admin.customer.index', [
            'customers' => $this->directory->paginate($filters, 20),
            'groups' => $this->directory->listGroups(),
            'statuses' => CustomerStatus::cases(),
            'search' => $search,
            'groupId' => $filters['group_id'],
            'status' => $filters['status'],
        ]);
    }

    public function show(int $customerId): View
    {
        $customer = $this->directory->find($customerId);
        abort_if($customer === null, 404);

        $canSeeFinance = Gate::forUser(Auth::guard('admin')->user())->allows('payment.view');
        $canSeeDebt = Gate::forUser(Auth::guard('admin')->user())->allows('credit.view');

        return view('admin.customer.show', [
            'customer' => $customer,
            'groups' => $this->directory->listGroups(),
            'histories' => $this->directory->groupHistory($customerId),
            'stats' => $this->orders->customerStats($customerId),
            'recentOrders' => $this->orders->list(['customer_id' => $customerId], 10),
            'payments' => $canSeeFinance ? $this->payments->listPayments(['customer_id' => $customerId], 20) : null,
            'creditAccount' => $canSeeDebt ? $this->credit->findAccountByCustomer($customerId) : null,
            'debts' => $canSeeDebt ? $this->credit->listDebtsByCustomer($customerId) : null,
            'ledger' => $canSeeDebt ? $this->credit->listTransactionsByCustomer($customerId, 30) : null,
        ]);
    }

    public function changeGroup(ChangeCustomerGroupRequest $request, int $customerId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $customerModel = Customer::query()->findOrFail($customerId);
        Gate::forUser($actor)->authorize('changeGroup', $customerModel);

        $data = $request->validated();

        $this->accounts->changeGroup(
            customerId: $customerId,
            toGroupId: (int) $data['customer_group_id'],
            changedByAdminId: $actor->adminId(),
            changedByAdminName: $actor->adminName(),
            reason: (string) $data['reason'],
        );

        return redirect()->route('admin.customers.show', $customerId)->with('success', 'Đã cập nhật nhóm khách hàng và ghi nhận lịch sử.');
    }

    public function toggleStatus(int $customerId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $customerModel = Customer::query()->findOrFail($customerId);
        Gate::forUser($actor)->authorize('updateStatus', $customerModel);

        $newStatus = $customerModel->status === CustomerStatus::ACTIVE
            ? CustomerStatus::LOCKED
            : CustomerStatus::ACTIVE;

        $this->accounts->setStatus(
            customerId: $customerId,
            status: $newStatus,
            actorAdminId: $actor->adminId(),
            actorAdminName: $actor->adminName(),
        );

        return redirect()->route('admin.customers.show', $customerId)->with('success', 'Đã cập nhật trạng thái tài khoản khách hàng.');
    }
}
