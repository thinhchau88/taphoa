<?php

declare(strict_types=1);

namespace App\Modules\Customer\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class CustomerGroupController extends Controller
{
    public function __construct(
        private readonly CustomerDirectory $customers,
        private readonly CustomerAccountService $accounts,
        private readonly PriceListDirectory $priceLists,
    ) {}

    public function index(): View
    {
        return view('admin.customer-group.index', [
            'groups' => $this->customers->listGroups(),
            'priceLists' => $this->priceLists->listAll(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:customer_groups,code'],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'default_price_list_id' => ['required', 'integer', 'exists:price_lists,id'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        $this->accounts->createGroup(
            code: (string) $data['code'],
            name: (string) $data['name'],
            description: isset($data['description']) ? (string) $data['description'] : null,
            defaultPriceListId: (int) $data['default_price_list_id'],
            sortOrder: (int) ($data['sort_order'] ?? 0),
            actorAdminId: $actor->adminId(),
            actorAdminName: $actor->adminName(),
        );

        return redirect()->route('admin.customer-groups.index')->with('success', 'Đã tạo nhóm khách hàng mới.');
    }

    public function update(Request $request, int $groupId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'default_price_list_id' => ['required', 'integer', 'exists:price_lists,id'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        $this->accounts->updateGroup(
            groupId: $groupId,
            name: (string) $data['name'],
            description: isset($data['description']) ? (string) $data['description'] : null,
            defaultPriceListId: (int) $data['default_price_list_id'],
            isActive: $request->boolean('is_active', true),
            sortOrder: (int) ($data['sort_order'] ?? 0),
            actorAdminId: $actor->adminId(),
            actorAdminName: $actor->adminName(),
        );

        return redirect()->route('admin.customer-groups.index')->with('success', 'Đã cập nhật nhóm khách hàng.');
    }
}
