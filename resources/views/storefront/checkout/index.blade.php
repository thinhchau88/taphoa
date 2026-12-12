<x-layouts.storefront title="Thanh toán đơn hàng" :breadcrumbs="[['label' => 'Giỏ hàng', 'url' => route('cart.index')], ['label' => 'Thanh toán']]" :header-cart-subtotal="$headerCartSubtotal ?? null">
    <h1 style="margin-bottom: 18px;">Thanh toán đơn hàng</h1>

    @php
        $defaultAddr = collect($addresses)->firstWhere('isDefault', true) ?? ($addresses[0] ?? null);
    @endphp

    <form method="POST" action="{{ route('checkout.place') }}" class="layout-split layout-split--checkout">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ 'chk-' . auth('customer')->id() . '-' . md5(json_encode($cart->items) ?: '') }}">

        <div style="display: grid; gap: 18px;">
            <section class="panel">
                <h2 style="font-size: 18px; margin-bottom: 12px;">1. Hình thức nhận hàng &amp; Địa chỉ</h2>
                <div style="display: flex; gap: 16px; margin-bottom: 14px;">
                    <label style="display: flex; align-items: center; gap: 6px;">
                        <input type="radio" name="fulfilment_type" value="DELIVERY" checked>
                        <span>Giao hàng tận nơi</span>
                    </label>
                    <label style="display: flex; align-items: center; gap: 6px;">
                        <input type="radio" name="fulfilment_type" value="PICKUP">
                        <span>Nhận tại cửa hàng</span>
                    </label>
                </div>

                @if (count($addresses) > 0)
                    <div style="margin-bottom: 12px;">
                        <div style="font-size: 13px; font-weight: 600; margin-bottom: 6px;">Sổ địa chỉ đã lưu:</div>
                        @foreach ($addresses as $addr)
                            <div class="text-muted" style="font-size: 13px;">• {{ $addr->recipientName }} ({{ $addr->phone }}): {{ $addr->fullAddress() }}</div>
                        @endforeach
                    </div>
                @endif

                <x-storefront.input name="delivery_recipient_name" label="Tên người nhận" :value="old('delivery_recipient_name', $defaultAddr?->recipientName ?? $customer->name)" required />
                <x-storefront.input name="delivery_phone" label="Số điện thoại nhận hàng" :value="old('delivery_phone', $defaultAddr?->phone ?? $customer->phone)" required />
                <x-storefront.input name="delivery_address" label="Địa chỉ giao hàng" :value="old('delivery_address', $defaultAddr?->fullAddress() ?? '')" />
                <x-storefront.textarea name="note" label="Ghi chú đơn hàng" :value="old('note')" />
            </section>

            <section class="panel">
                <h2 style="font-size: 18px; margin-bottom: 12px;">2. Phương thức thanh toán</h2>
                <div style="display: grid; gap: 10px;">
                    <label style="display: flex; align-items: center; gap: 8px;">
                        <input type="radio" name="payment_method_code" value="COD" checked>
                        <span>Thanh toán khi nhận hàng (COD)</span>
                    </label>
                    @if ($bankTransferAvailable)
                        <label style="display: flex; align-items: center; gap: 8px;">
                            <input type="radio" name="payment_method_code" value="BANK_TRANSFER">
                            <span>Chuyển khoản ngân hàng (thông tin chuyển khoản hiển thị sau khi đặt hàng)</span>
                        </label>
                    @endif
                    @if (in_array('MOMO', $gatewayCodes, true))
                        <label style="display: flex; align-items: center; gap: 8px;">
                            <input type="radio" name="payment_method_code" value="MOMO">
                            <span>Ví điện tử MoMo</span>
                        </label>
                    @endif
                    @if (in_array('ZALOPAY', $gatewayCodes, true))
                        <label style="display: flex; align-items: center; gap: 8px;">
                            <input type="radio" name="payment_method_code" value="ZALOPAY">
                            <span>ZaloPay</span>
                        </label>
                    @endif
                    @if ($customer->creditEnabled)
                        <label style="display: flex; align-items: center; gap: 8px;">
                            <input type="radio" name="payment_method_code" value="CREDIT">
                            <span>Mua ghi nợ (Công nợ đã được duyệt)</span>
                        </label>
                    @endif
                </div>
            </section>
        </div>

        <aside class="panel">
            @php
                $grossSubtotalMoney = \App\Shared\Money\Money::fromDecimal($cart->itemsGrossSubtotal ?? $cart->subtotal);
                $productDiscountMoney = \App\Shared\Money\Money::fromDecimal($cart->productDiscountTotal);
                $subtotalMoney = \App\Shared\Money\Money::fromDecimal($cart->subtotal);
                $shippingMoney = \App\Shared\Money\Money::fromDecimal($shippingFee);
                $estimatedGrandTotal = $subtotalMoney->add($shippingMoney);
            @endphp
            <h2 style="font-size: 18px; margin-bottom: 12px;">Đơn hàng ({{ $cart->totalQuantity }} sản phẩm)</h2>
            <div style="display: grid; gap: 8px; margin-bottom: 14px;">
                @foreach ($cart->items as $item)
                    <div style="display: flex; justify-content: space-between; align-items: baseline; gap: 8px; font-size: 13px;">
                        <span>
                            {{ $item->productName }} ({{ $item->unitName }}) × {{ $item->quantity }}
                            @if ($item->discountLabel !== null)
                                <span class="badge badge--sale" style="height: 20px; padding: 0 6px; font-size: 11px;">{{ $item->discountLabel }}</span>
                            @endif
                        </span>
                        <span style="text-align: right; white-space: nowrap;">
                            <strong>{{ \App\Shared\Money\Money::fromDecimal($item->lineTotal)->format() }}</strong>
                            @if ($item->originalUnitPrice !== null)
                                <div class="cart-table__old-price">{{ \App\Shared\Money\Money::fromDecimal($item->originalUnitPrice)->multiply($item->quantity)->format() }}</div>
                            @endif
                        </span>
                    </div>
                @endforeach
            </div>

            <x-storefront.input name="promo_code" label="Mã giảm giá (tối đa 1 mã/đơn, kết hợp giảm giá sản phẩm)" :value="old('promo_code')" />

            <div style="border-top: 1px solid var(--color-border); padding-top: 10px; display: grid; gap: 6px; margin-bottom: 16px;">
                @if ($productDiscountMoney->amount() > 0)
                    <div style="display: flex; justify-content: space-between;">
                        <span>Tổng tiền hàng:</span>
                        <strong>{{ $grossSubtotalMoney->format() }}</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; color: var(--color-danger);">
                        <span>Giảm giá sản phẩm:</span>
                        <strong>-{{ $productDiscountMoney->format() }}</strong>
                    </div>
                @endif
                <div style="display: flex; justify-content: space-between;">
                    <span>Tạm tính:</span>
                    <strong>{{ $subtotalMoney->format() }}</strong>
                </div>
                <div style="display: flex; justify-content: space-between;">
                    <span>Phí giao hàng dự kiến:</span>
                    <strong>{{ $shippingMoney->format() }}</strong>
                </div>
                <div style="display: flex; justify-content: space-between; font-size: 18px; padding-top: 8px; border-top: 1px solid var(--color-border);">
                    <span>Tổng dự kiến:</span>
                    <strong class="price">{{ $estimatedGrandTotal->format() }}</strong>
                </div>
            </div>

            <x-storefront.button type="submit" variant="primary" style="width: 100%;">Xác nhận đặt hàng</x-storefront.button>
        </aside>
    </form>
</x-layouts.storefront>
