<x-layouts.storefront title="Giỏ hàng" :breadcrumbs="[['label' => 'Giỏ hàng']]" :header-cart-subtotal="$headerCartSubtotal ?? null">
    <h1 class="page-title">Giỏ hàng của bạn</h1>

    @if (! empty($cart->unavailableNotices))
        <div class="alert alert--warning" role="alert">
            <div class="alert__icon"><i class="ti ti-alert-triangle" aria-hidden="true"></i></div>
            <div class="alert__body">
                @foreach ($cart->unavailableNotices as $notice)
                    <div>{{ $notice }}</div>
                @endforeach
            </div>
        </div>
    @endif

    @if (count($cart->items) === 0)
        <div class="empty-state panel">
            <div class="empty-state__icon"><i class="ti ti-shopping-cart-off"></i></div>
            <h2>Giỏ hàng đang trống</h2>
            <p class="text-muted">Hãy chọn thêm sản phẩm từ cửa hàng để tiếp tục mua sắm.</p>
            <x-storefront.button :href="route('products.index')" variant="primary">Khám phá sản phẩm</x-storefront.button>
        </div>
    @else
        @php
            $hasUnavailableItems = false;
            foreach ($cart->items as $ci) {
                if (! $ci->isAvailable) {
                    $hasUnavailableItems = true;
                    break;
                }
            }
            $subtotalMoney = \App\Shared\Money\Money::fromDecimal($cart->subtotal);
            $grossSubtotalMoney = \App\Shared\Money\Money::fromDecimal($cart->itemsGrossSubtotal ?? $cart->subtotal);
            $productDiscountMoney = \App\Shared\Money\Money::fromDecimal($cart->productDiscountTotal);
            $estimatedShipping = ($freeShipping['enabled'] && $freeShipping['qualified'])
                ? \App\Shared\Money\Money::zero()
                : $flatShippingFee;
            $estimatedTotal = $subtotalMoney->add($estimatedShipping);
        @endphp

        <div class="cart-layout">
            <div class="cart-main">
                @if ($freeShipping['enabled'])
                    <div class="shipping-progress shipping-progress--banner {{ $freeShipping['qualified'] ? 'shipping-progress--qualified' : '' }}">
                        <div class="shipping-progress__text">
                            <i class="ti {{ $freeShipping['qualified'] ? 'ti-circle-check' : 'ti-package' }}" aria-hidden="true"></i>
                            @if ($freeShipping['qualified'])
                                <span>Chúc mừng! Đơn hàng của bạn được <strong>miễn phí giao hàng</strong>.</span>
                            @else
                                <span>Thêm <strong>{{ $freeShipping['remaining_formatted'] }}</strong> vào giỏ hàng để được <strong>miễn phí giao hàng</strong>!</span>
                            @endif
                        </div>
                        <div class="shipping-progress__track" role="progressbar" aria-valuenow="{{ $freeShipping['percent'] }}" aria-valuemin="0" aria-valuemax="100">
                            <div class="shipping-progress__fill" style="width: {{ $freeShipping['percent'] }}%;"></div>
                        </div>
                    </div>
                @endif

                <div class="card cart-table-card">
                    <div class="table-wrap">
                        <table class="table cart-table">
                            <thead>
                                <tr>
                                    <th>Sản phẩm</th>
                                    <th class="is-numeric">Đơn giá</th>
                                    <th>Số lượng</th>
                                    <th class="is-numeric">Thành tiền</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($cart->items as $item)
                                    <tr class="{{ ! $item->isAvailable ? 'cart-table__row--warn' : '' }}">
                                        <td>
                                            <div class="cart-item-cell">
                                                <a href="{{ route('products.show', $item->productSlug) }}" class="cart-item-cell__thumb">
                                                    @if ($item->imageUrl)
                                                        <img src="{{ $item->imageUrl }}" alt="{{ $item->productName }}" loading="lazy" decoding="async">
                                                    @else
                                                        <span class="cart-item-cell__placeholder" aria-hidden="true"><i class="ti ti-photo"></i></span>
                                                    @endif
                                                </a>
                                                <div class="cart-item-cell__info">
                                                    <a href="{{ route('products.show', $item->productSlug) }}" class="cart-item-cell__name">
                                                        {{ $item->productName }}
                                                    </a>
                                                    <div class="cart-item-cell__meta">
                                                        {{ $item->variantName ? $item->variantName.' · ' : '' }}{{ $item->unitName }}
                                                    </div>
                                                    @if (! $item->isAvailable)
                                                        <div class="cart-item-cell__status">
                                                            @if ($item->availableQuantity <= 0)
                                                                <span class="badge badge--danger-soft">Hết hàng</span>
                                                            @else
                                                                <span class="badge badge--danger-soft">Chỉ còn {{ $item->availableQuantity }} {{ $item->unitName }}</span>
                                                            @endif
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                        <td class="is-numeric">
                                            <div>{{ \App\Shared\Money\Money::fromDecimal($item->unitPrice)->format() }}</div>
                                            @if ($item->originalUnitPrice !== null)
                                                <div class="cart-table__old-price">{{ \App\Shared\Money\Money::fromDecimal($item->originalUnitPrice)->format() }}</div>
                                            @endif
                                            @if ($item->discountLabel !== null)
                                                <span class="badge badge--sale">{{ $item->discountLabel }}</span>
                                            @endif
                                        </td>
                                        <td>
                                            <form method="POST" action="{{ route('cart.items.update', $item->variantUnitId) }}" class="cart-qty-form" data-qty-form>
                                                @csrf
                                                @method('PATCH')
                                                <div class="qty-stepper" data-qty-stepper data-auto-submit="true">
                                                    <button type="button" class="qty-stepper__btn" data-qty-dec aria-label="Giảm số lượng">−</button>
                                                    <input
                                                        type="number"
                                                        name="quantity"
                                                        value="{{ $item->quantity }}"
                                                        min="1"
                                                        max="{{ max(1, $item->availableQuantity) }}"
                                                        class="qty-stepper__input"
                                                        aria-label="Số lượng {{ $item->productName }}"
                                                    >
                                                    <button type="button" class="qty-stepper__btn" data-qty-inc aria-label="Tăng số lượng">+</button>
                                                </div>
                                                <noscript>
                                                    <button type="submit" class="btn btn--outline btn--sm">Cập nhật</button>
                                                </noscript>
                                            </form>
                                        </td>
                                        <td class="is-numeric cart-table__subtotal">{{ \App\Shared\Money\Money::fromDecimal($item->lineTotal)->format() }}</td>
                                        <td class="is-numeric">
                                            <form method="POST" action="{{ route('cart.items.remove', $item->variantUnitId) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="cart-remove-btn" title="Xóa khỏi giỏ" aria-label="Xóa {{ $item->productName }}">
                                                    <i class="ti ti-x" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="cart-table-card__footer">
                        <a href="{{ route('products.index') }}" class="cart-continue-link">
                            <i class="ti ti-arrow-left" aria-hidden="true"></i> Tiếp tục mua sắm
                        </a>
                        <form method="POST" action="{{ route('cart.clear') }}">
                            @csrf
                            <button type="submit" class="btn btn--secondary btn--sm">Xóa tất cả</button>
                        </form>
                    </div>
                </div>
            </div>

            <aside class="card cart-totals">
                <h2 class="cart-totals__title">Tóm tắt đơn hàng</h2>

                <div class="cart-totals__row">
                    <span>Tổng số lượng</span>
                    <strong>{{ $cart->totalQuantity }} sản phẩm</strong>
                </div>

                @if ($productDiscountMoney->amount() > 0)
                    <div class="cart-totals__row">
                        <span>Tổng tiền hàng</span>
                        <strong>{{ $grossSubtotalMoney->format() }}</strong>
                    </div>
                    <div class="cart-totals__row cart-totals__row--discount">
                        <span>Giảm giá sản phẩm</span>
                        <strong>-{{ $productDiscountMoney->format() }}</strong>
                    </div>
                @endif

                <div class="cart-totals__row">
                    <span>Tạm tính</span>
                    <strong>{{ $subtotalMoney->format() }}</strong>
                </div>

                <div class="cart-totals__row">
                    <span>Phí giao hàng dự kiến</span>
                    @if ($freeShipping['enabled'] && $freeShipping['qualified'])
                        <strong class="text-success">Miễn phí</strong>
                    @elseif ($flatShippingFee->amount() > 0)
                        <strong>{{ $flatShippingFee->format() }}</strong>
                    @else
                        <span class="text-muted">Tính khi thanh toán</span>
                    @endif
                </div>

                <div class="cart-totals__total">
                    <span>Tổng dự kiến</span>
                    <strong class="price">{{ $estimatedTotal->format() }}</strong>
                </div>

                @if ($hasUnavailableItems)
                    <p class="cart-totals__warn">Một số sản phẩm trong giỏ hiện không đủ tồn kho khả dụng. Vui lòng điều chỉnh số lượng hoặc xóa trước khi đặt hàng.</p>
                @endif

                @if (auth('customer')->check())
                    <x-storefront.button
                        :href="route('checkout.index')"
                        variant="primary"
                        class="btn--block {{ $hasUnavailableItems ? 'is-disabled' : '' }}"
                    >Tiến hành thanh toán</x-storefront.button>
                @else
                    <x-storefront.button :href="route('login')" variant="primary" class="btn--block">Đăng nhập để đặt hàng</x-storefront.button>
                @endif
            </aside>
        </div>
    @endif
</x-layouts.storefront>
