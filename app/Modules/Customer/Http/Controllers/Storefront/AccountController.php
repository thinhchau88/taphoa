<?php

declare(strict_types=1);

namespace App\Modules\Customer\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Contracts\CustomerAddressBook;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Customer\Http\Requests\ChangeCustomerPasswordRequest;
use App\Modules\Customer\Http\Requests\UpdateCustomerProfileRequest;
use App\Modules\Order\Contracts\OrderDirectory;
use App\Modules\Order\DTOs\OrderData;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Payment\Contracts\BankTransferInstructions;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\Payment\DTOs\BankTransferInfo;
use App\Modules\Sales\Contracts\SaleCheckout;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class AccountController extends Controller
{
    public function __construct(
        private readonly CustomerDirectory $directory,
        private readonly CustomerAccountService $accounts,
        private readonly CustomerAddressBook $addresses,
        private readonly OrderDirectory $orders,
        private readonly PaymentProcessor $payments,
        private readonly SaleCheckout $sales,
        private readonly BankTransferInstructions $bankTransfer,
    ) {}

    public function index(): View
    {
        $customerId = (int) Auth::guard('customer')->id();
        $customer = $this->directory->find($customerId);
        abort_if($customer === null, 404);

        return view('storefront.account.index', [
            'customer' => $customer,
            'addresses' => $this->addresses->listByCustomer($customerId),
        ]);
    }

    public function update(UpdateCustomerProfileRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $this->accounts->updateProfile(
            customerId: (int) Auth::guard('customer')->id(),
            name: (string) $data['name'],
            phone: (string) $data['phone'],
            email: isset($data['email']) ? (string) $data['email'] : null,
        );

        return redirect()->route('account.index')->with('success', 'Đã cập nhật thông tin cá nhân.');
    }

    public function storeAddress(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'recipient_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:20'],
            'address_line' => ['required', 'string', 'max:300'],
            'ward' => ['nullable', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'province' => ['nullable', 'string', 'max:120'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $this->addresses->create((int) Auth::guard('customer')->id(), [
            'recipient_name' => $data['recipient_name'],
            'phone' => $data['phone'],
            'address_line' => $data['address_line'],
            'ward' => $data['ward'] ?? null,
            'district' => $data['district'] ?? null,
            'province' => $data['province'] ?? null,
            'is_default' => (bool) ($data['is_default'] ?? false),
        ]);

        return redirect()->route('account.index')->with('success', 'Đã thêm địa chỉ giao hàng.');
    }

    public function setDefaultAddress(int $addressId): RedirectResponse
    {
        $this->addresses->setDefault((int) Auth::guard('customer')->id(), $addressId);

        return redirect()->route('account.index')->with('success', 'Đã đặt địa chỉ mặc định.');
    }

    public function destroyAddress(int $addressId): RedirectResponse
    {
        $this->addresses->delete((int) Auth::guard('customer')->id(), $addressId);

        return redirect()->route('account.index')->with('success', 'Đã xóa địa chỉ.');
    }

    public function orders(): View
    {
        $customerId = (int) Auth::guard('customer')->id();
        $customer = $this->directory->find($customerId);
        abort_if($customer === null, 404);

        return view('storefront.account.orders', [
            'customer' => $customer,
            'orders' => $this->orders->list(['customer_id' => $customerId]),
        ]);
    }

    public function showOrder(int $orderId): View
    {
        $customerId = (int) Auth::guard('customer')->id();
        $customer = $this->directory->find($customerId);
        $order = $this->orders->find($orderId);
        abort_if($customer === null || $order === null || $order->customerId !== $customerId, 404);

        return view('storefront.account.order-show', [
            'customer' => $customer,
            'order' => $order,
            'orderPayments' => $this->payments->listPayments(['order_id' => $order->id]),
            'bankTransfer' => $this->bankTransferFor($order),
        ]);
    }

    private function bankTransferFor(OrderData $order): ?BankTransferInfo
    {
        $due = bcsub($order->grandTotal, $order->paidAmount, 2);
        if ($order->paymentMethodCode !== 'BANK_TRANSFER' || $order->status === OrderStatus::CANCELLED || bccomp($due, '0', 2) <= 0) {
            return null;
        }

        return $this->bankTransfer->instructionsFor($order->code, $due);
    }

    public function cancelOrder(Request $request, int $orderId): RedirectResponse
    {
        $customerId = (int) Auth::guard('customer')->id();
        $customer = $this->directory->find($customerId);
        $order = $this->orders->find($orderId);
        abort_if($customer === null || $order === null || $order->customerId !== $customerId, 404);

        if ($order->status !== OrderStatus::PENDING) {
            throw new BusinessException('Chỉ có thể hủy đơn hàng khi đơn đang ở trạng thái Chờ xác nhận.', 'account.order_cannot_cancel');
        }

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $this->sales->cancelOrder(
            orderId: $order->id,
            reason: trim((string) ($data['reason'] ?? '')) ?: 'Khách hàng yêu cầu hủy đơn',
            actorType: AuditLogger::ACTOR_CUSTOMER,
            actorId: $customer->id,
            actorName: $customer->name,
        );

        return redirect()->route('account.orders.show', $order->id)->with('success', 'Đã hủy đơn hàng.');
    }

    public function showPasswordForm(): View
    {
        return view('storefront.account.password');
    }

    public function updatePassword(ChangeCustomerPasswordRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $this->accounts->changePassword(
            customerId: (int) Auth::guard('customer')->id(),
            newPassword: (string) $data['password'],
        );

        $request->session()->regenerate();

        return redirect()->route('account.password')->with('success', 'Đã đổi mật khẩu thành công.');
    }
}
