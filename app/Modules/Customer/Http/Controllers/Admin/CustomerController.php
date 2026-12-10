<?php

declare(strict_types=1);

namespace App\Modules\Customer\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Customer\Enums\CustomerStatus;
use App\Modules\Customer\Http\Requests\ChangeCustomerGroupRequest;
use App\Modules\Customer\Models\Customer;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class CustomerController extends Controller
{
    public function __construct(
        private readonly CustomerDirectory $directory,
        private readonly CustomerAccountService $accounts,
    ) {}

    public function index(Request $request): View
    {
        $search = $request->string('q')->toString();

        return view('admin.customer.index', [
            'customers' => $this->directory->listAll($search !== '' ? $search : null),
            'search' => $search,
        ]);
    }

    public function show(int $customerId): View
    {
        $customer = $this->directory->find($customerId);
        abort_if($customer === null, 404);

        return view('admin.customer.show', [
            'customer' => $customer,
            'groups' => $this->directory->listGroups(),
            'histories' => $this->directory->groupHistory($customerId),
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
