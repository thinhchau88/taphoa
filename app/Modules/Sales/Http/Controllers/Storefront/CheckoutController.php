<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Modules\Cart\Contracts\CartServiceContract;
use App\Modules\Customer\Contracts\CustomerAddressBook;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Order\Enums\FulfilmentType;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Payment\Contracts\BankTransferInstructions;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\Promotion\Contracts\PromotionDirectory;
use App\Modules\Promotion\DTOs\PromotionLineInput;
use App\Modules\Sales\Contracts\SaleCheckout;
use App\Modules\Sales\DTOs\PlaceSaleRequest;
use App\Modules\Sales\DTOs\SaleLineInput;
use App\Modules\Setting\Contracts\SettingReader;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class CheckoutController extends Controller
{
    public function __construct(
        private readonly CartServiceContract $carts,
        private readonly CustomerDirectory $customers,
        private readonly CustomerAddressBook $addresses,
        private readonly PromotionDirectory $promotions,
        private readonly SaleCheckout $sales,
        private readonly SettingReader $settings,
        private readonly BankTransferInstructions $bankTransfer,
        private readonly PaymentProcessor $payments,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $customerId = (int) Auth::guard('customer')->id();
        $customer = $this->customers->find($customerId);
        abort_if($customer === null, 404);

        $cart = $this->carts->getCart($customerId, $request->session()->getId());
        if ($cart->items === []) {
            return redirect()->route('cart.index')->with('error', 'Giỏ hàng của bạn đang trống.');
        }

        $flatShipping = $this->settings->string('shipping.flat_fee', '0');
        $freeThreshold = $this->settings->get('shipping.free_threshold');
        $shippingFee = $flatShipping;
        if ($freeThreshold !== null && $freeThreshold !== '' && Money::fromDecimal($cart->subtotal)->compareTo(Money::fromDecimal((string) $freeThreshold)) >= 0) {
            $shippingFee = '0.00';
        }

        return view('storefront.checkout.index', [
            'customer' => $customer,
            'cart' => $cart,
            'addresses' => $this->addresses->listByCustomer($customerId),
            'shippingFee' => $shippingFee,
            'activePromotions' => $this->promotions->listActive(),
            'bankTransferAvailable' => $this->bankTransfer->isAvailable(),
            'gatewayCodes' => $this->payments->availableGatewayCodes(),
            'headerCartSubtotal' => Money::fromDecimal($cart->subtotal)->format(),
        ]);
    }

    public function place(Request $request): RedirectResponse
    {
        $customerId = (int) Auth::guard('customer')->id();
        $customer = $this->customers->find($customerId);
        abort_if($customer === null, 404);

        $data = $request->validate([
            'fulfilment_type' => ['required', 'in:DELIVERY,PICKUP'],
            'delivery_recipient_name' => ['required_if:fulfilment_type,DELIVERY', 'nullable', 'string', 'max:150'],
            'delivery_phone' => ['required_if:fulfilment_type,DELIVERY', 'nullable', 'string', 'max:20'],
            'delivery_address' => ['required_if:fulfilment_type,DELIVERY', 'nullable', 'string', 'max:500'],
            'delivery_ward' => ['nullable', 'string', 'max:120'],
            'delivery_district' => ['nullable', 'string', 'max:120'],
            'delivery_province' => ['nullable', 'string', 'max:120'],
            'payment_method_code' => ['required', 'in:COD,BANK_TRANSFER,MOMO,ZALOPAY,CREDIT'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);

        if ($data['payment_method_code'] === 'CREDIT' && ! $customer->creditEnabled) {
            throw new BusinessException('Tài khoản của bạn chưa được cấp phép mua hàng ghi nợ.', 'checkout.credit_not_allowed');
        }

        if ($data['payment_method_code'] === 'BANK_TRANSFER' && ! $this->bankTransfer->isAvailable()) {
            throw new BusinessException('Cửa hàng chưa mở thanh toán chuyển khoản. Vui lòng chọn phương thức khác.', 'checkout.bank_transfer_unavailable');
        }

        $cart = $this->carts->getCart($customerId, $request->session()->getId());
        if ($cart->items === []) {
            return redirect()->route('cart.index')->with('error', 'Giỏ hàng của bạn đang trống.');
        }

        $lines = array_map(
            fn ($item): SaleLineInput => new SaleLineInput($item->variantUnitId, $item->quantity),
            $cart->items,
        );

        if ($request->has('promo_codes')) {
            throw new BusinessException('Chỉ được áp dụng tối đa 1 mã khuyến mãi cho mỗi đơn hàng.', 'promotion.multiple_coupons_not_allowed');
        }

        // One coupon per order, evaluated strictly on post-product-discount eligible line totals.
        $orderDiscount = '0.00';
        $usageId = null;
        if (isset($data['promo_code']) && trim((string) $data['promo_code']) !== '') {
            $result = $this->promotions->evaluate(
                (string) $data['promo_code'],
                $customerId,
                array_map(
                    fn ($item): PromotionLineInput => new PromotionLineInput(
                        productId: $item->productId,
                        variantUnitId: $item->variantUnitId,
                        quantity: $item->quantity,
                        unitPrice: $item->unitPrice,
                        lineTotal: $item->lineTotal,
                    ),
                    $cart->items,
                ),
            );
            $orderDiscount = $result->discountAmount;
            $usageId = $this->promotions->reserveUsage($result, $customerId);
        }

        $fulfilment = FulfilmentType::from($data['fulfilment_type']);
        $shippingFee = '0.00';
        if ($fulfilment === FulfilmentType::DELIVERY) {
            $flatShipping = $this->settings->string('shipping.flat_fee', '0');
            $freeThreshold = $this->settings->get('shipping.free_threshold');
            $shippingFee = $flatShipping;
            if ($freeThreshold !== null && $freeThreshold !== '' && Money::fromDecimal($cart->subtotal)->compareTo(Money::fromDecimal((string) $freeThreshold)) >= 0) {
                $shippingFee = '0.00';
            }
        }

        try {
            $order = $this->sales->placeOnlineOrder(new PlaceSaleRequest(
                channel: OrderChannel::ONLINE,
                fulfilmentType: $fulfilment,
                customerId: $customerId,
                paymentMethodCode: $data['payment_method_code'],
                lines: $lines,
                shippingFee: $shippingFee,
                orderDiscountAmount: $orderDiscount,
                deliveryRecipientName: $data['delivery_recipient_name'] ?? $customer->name,
                deliveryPhone: $data['delivery_phone'] ?? $customer->phone,
                deliveryAddress: $data['delivery_address'] ?? null,
                deliveryWard: $data['delivery_ward'] ?? null,
                deliveryDistrict: $data['delivery_district'] ?? null,
                deliveryProvince: $data['delivery_province'] ?? null,
                note: $data['note'] ?? null,
                idempotencyKey: $data['idempotency_key'] ?? null,
                actorName: $customer->name,
                returnUrl: route('orders.track'),
                ipnUrl: route('webhook.payments.ipn', ['gateway' => strtolower($data['payment_method_code'])]),
            ));
        } catch (\Throwable $e) {
            if ($usageId !== null) {
                $this->promotions->releaseUsage($usageId);
            }

            throw $e;
        }

        if ($usageId !== null) {
            $this->promotions->attachOrder($usageId, $order->id);
        }

        $this->carts->clear($customerId, $request->session()->getId());

        return redirect()
            ->route('account.orders.show', $order->id)
            ->with('success', "Đặt hàng thành công! Mã đơn hàng: {$order->code}");
    }
}
