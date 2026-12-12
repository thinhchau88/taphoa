@php
    $subtotalFormatted = \App\Shared\Money\Money::fromDecimal($cart->subtotal)->format();
    $productDiscountMoney = \App\Shared\Money\Money::fromDecimal($cart->productDiscountTotal);
@endphp

<div class="mini-cart__inner">
    @if (! empty($cart->unavailableNotices))
        <div class="mini-cart__notices" role="alert">
            @foreach ($cart->unavailableNotices as $notice)
                <div class="mini-cart__notice-item">
                    <i class="ti ti-alert-triangle" aria-hidden="true"></i>
                    <span>{{ $notice }}</span>
                </div>
            @endforeach
        </div>
    @endif

    @if ($freeShipping['enabled'])
        <div class="shipping-progress {{ $freeShipping['qualified'] ? 'shipping-progress--qualified' : '' }}">
            <div class="shipping-progress__text">
                <i class="ti {{ $freeShipping['qualified'] ? 'ti-circle-check' : 'ti-truck-delivery' }}" aria-hidden="true"></i>
                @if ($freeShipping['qualified'])
                    <span>Đơn hàng của bạn đã đủ điều kiện <strong>miễn phí giao hàng</strong>!</span>
                @else
                    <span>Mua thêm <strong>{{ $freeShipping['remaining_formatted'] }}</strong> để được <strong>miễn phí giao hàng</strong>!</span>
                @endif
            </div>
            <div class="shipping-progress__track" role="progressbar" aria-valuenow="{{ $freeShipping['percent'] }}" aria-valuemin="0" aria-valuemax="100">
                <div class="shipping-progress__fill" style="width: {{ $freeShipping['percent'] }}%;"></div>
            </div>
        </div>
    @endif

    @if (count($cart->items) === 0)
        <div class="mini-cart__empty">
            <div class="mini-cart__empty-icon" aria-hidden="true">
                <i class="ti ti-shopping-cart-off"></i>
            </div>
            <div class="mini-cart__empty-title">Giỏ hàng đang trống</div>
            <p class="text-muted mini-cart__empty-desc">Hãy chọn thêm sản phẩm từ cửa hàng để tiếp tục mua sắm.</p>
            <a href="{{ route('products.index') }}" class="btn btn--primary btn--sm">Khám phá sản phẩm</a>
        </div>
    @else
        <div class="mini-cart__items">
            @foreach ($cart->items as $item)
                <div class="mini-cart__item {{ ! $item->isAvailable ? 'is-unavailable' : '' }}">
                    <a href="{{ route('products.show', $item->productSlug) }}" class="mini-cart__thumb">
                        @if ($item->imageUrl)
                            <img src="{{ $item->imageUrl }}" alt="{{ $item->productName }}" loading="lazy" decoding="async">
                        @else
                            <span class="mini-cart__thumb-placeholder" aria-hidden="true"><i class="ti ti-photo"></i></span>
                        @endif
                    </a>

                    <div class="mini-cart__info">
                        <a href="{{ route('products.show', $item->productSlug) }}" class="mini-cart__name">
                            {{ $item->productName }}
                        </a>
                        <div class="mini-cart__meta">
                            @if ($item->variantName)
                                <span>{{ $item->variantName }}</span> ·
                            @endif
                            <span>{{ $item->unitName }}</span>
                        </div>

                        @if (! $item->isAvailable)
                            <div class="mini-cart__warning">
                                @if ($item->availableQuantity <= 0)
                                    <span class="badge badge--danger-soft">Hết hàng</span>
                                @else
                                    <span class="badge badge--danger-soft">Chỉ còn {{ $item->availableQuantity }} {{ $item->unitName }}</span>
                                @endif
                            </div>
                        @endif

                        <div class="mini-cart__price-row">
                            <span class="mini-cart__unit-price">
                                {{ $item->quantity }} × <strong>{{ \App\Shared\Money\Money::fromDecimal($item->unitPrice)->format() }}</strong>
                                @if ($item->originalUnitPrice !== null)
                                    <span class="mini-cart__old-price">{{ \App\Shared\Money\Money::fromDecimal($item->originalUnitPrice)->format() }}</span>
                                @endif
                                @if ($item->discountLabel !== null)
                                    <span class="badge badge--sale mini-cart__discount-badge">{{ $item->discountLabel }}</span>
                                @endif
                            </span>
                            <span class="mini-cart__line-total">
                                {{ \App\Shared\Money\Money::fromDecimal($item->lineTotal)->format() }}
                            </span>
                        </div>

                        <div class="mini-cart__controls">
                            <div class="qty-stepper qty-stepper--sm">
                                <button
                                    type="button"
                                    class="qty-stepper__btn"
                                    data-mini-cart-qty
                                    data-url="{{ route('cart.items.update', $item->variantUnitId) }}"
                                    data-qty="{{ max(0, $item->quantity - 1) }}"
                                    aria-label="Giảm số lượng {{ $item->productName }}"
                                >−</button>
                                <span class="qty-stepper__value">{{ $item->quantity }}</span>
                                <button
                                    type="button"
                                    class="qty-stepper__btn"
                                    data-mini-cart-qty
                                    data-url="{{ route('cart.items.update', $item->variantUnitId) }}"
                                    data-qty="{{ $item->quantity + 1 }}"
                                    @if ($item->availableQuantity <= $item->quantity) disabled @endif
                                    aria-label="Tăng số lượng {{ $item->productName }}"
                                >+</button>
                            </div>

                            <button
                                type="button"
                                class="mini-cart__remove"
                                data-mini-cart-remove
                                data-url="{{ route('cart.items.remove', $item->variantUnitId) }}"
                                aria-label="Xóa {{ $item->productName }}"
                            >
                                <i class="ti ti-trash" aria-hidden="true"></i>
                                <span>Xóa</span>
                            </button>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mini-cart__footer">
            <div class="mini-cart__summary-row">
                <span>Tổng số lượng:</span>
                <strong>{{ $cart->totalQuantity }} sản phẩm</strong>
            </div>
            @if ($productDiscountMoney->amount() > 0)
                <div class="mini-cart__summary-row mini-cart__summary-row--discount">
                    <span>Giảm giá sản phẩm:</span>
                    <strong>-{{ $productDiscountMoney->format() }}</strong>
                </div>
            @endif
            <div class="mini-cart__subtotal-row">
                <span>Tạm tính:</span>
                <strong class="price mini-cart__subtotal">{{ $subtotalFormatted }}</strong>
            </div>

            @if ($hasUnavailableItems)
                <p class="mini-cart__checkout-note">Vui lòng cập nhật hoặc xóa sản phẩm hết hàng trước khi thanh toán.</p>
            @endif

            <div class="mini-cart__actions">
                <a href="{{ route('cart.index') }}" class="btn btn--primary">Xem giỏ hàng</a>
                @if (auth('customer')->check())
                    <a
                        href="{{ route('checkout.index') }}"
                        class="btn btn--outline {{ $hasUnavailableItems ? 'is-disabled' : '' }}"
                        @if ($hasUnavailableItems) aria-disabled="true" tabindex="-1" @endif
                    >Thanh toán</a>
                @else
                    <a href="{{ route('login') }}" class="btn btn--outline">Đăng nhập</a>
                @endif
            </div>
        </div>
    @endif
</div>
