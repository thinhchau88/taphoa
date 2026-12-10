<x-layouts.storefront title="Giỏ hàng" :breadcrumbs="[['label' => 'Giỏ hàng']]">
    <h1 style="margin-bottom: 18px;">Giỏ hàng của bạn</h1>

    @if (count($cart->items) === 0)
        <div class="empty-state panel">
            <div class="empty-state__icon"><i class="ti ti-shopping-cart-off"></i></div>
            <h2>Giỏ hàng đang trống</h2>
            <p class="text-muted">Hãy chọn thêm sản phẩm từ cửa hàng để tiếp tục mua sắm.</p>
            <x-storefront.button :href="route('products.index')" variant="primary">Khám phá sản phẩm</x-storefront.button>
        </div>
    @else
        <div style="display: grid; grid-template-columns: 1fr 320px; gap: 24px; align-items: start;">
            <div class="panel">
                <x-storefront.table>
                    <thead>
                        <tr>
                            <th>Sản phẩm</th>
                            <th>Đơn giá</th>
                            <th>Số lượng</th>
                            <th>Thành tiền</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($cart->items as $item)
                            <tr>
                                <td>
                                    <a href="{{ route('products.show', $item->productSlug) }}" style="font-weight: 600;">{{ $item->productName }}</a>
                                    <div class="text-muted" style="font-size: 12px;">{{ $item->variantName ? $item->variantName . ' · ' : '' }}{{ $item->unitName }} (Còn {{ $item->availableQuantity }})</div>
                                </td>
                                <td>{{ number_format((float) $item->unitPrice, 0, ',', '.') }} ₫</td>
                                <td>
                                    <form method="POST" action="{{ route('cart.items.update', $item->variantUnitId) }}" style="display: flex; gap: 6px; align-items: center;">
                                        @csrf
                                        @method('PATCH')
                                        <input type="number" name="quantity" value="{{ $item->quantity }}" min="1" max="{{ $item->availableQuantity }}" style="width: 68px; padding: 4px 6px; border: 1px solid var(--color-border); border-radius: var(--radius-sm);">
                                        <button type="submit" class="btn btn--outline" style="padding: 4px 8px; font-size: 12px;">Cập nhật</button>
                                    </form>
                                </td>
                                <td style="font-weight: 700;">{{ number_format((float) $item->lineTotal, 0, ',', '.') }} ₫</td>
                                <td>
                                    <form method="POST" action="{{ route('cart.items.remove', $item->variantUnitId) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn--outline" style="padding: 4px 8px; font-size: 12px; color: var(--color-danger);">Xóa</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-storefront.table>

                <div style="margin-top: 12px; display: flex; justify-content: space-between;">
                    <a href="{{ route('products.index') }}">← Tiếp tục mua sắm</a>
                    <form method="POST" action="{{ route('cart.clear') }}">
                        @csrf
                        <button type="submit" class="btn btn--outline" style="color: var(--color-danger);">Xóa toàn bộ giỏ</button>
                    </form>
                </div>
            </div>

            <aside class="panel">
                <h2 style="font-size: 18px; margin-bottom: 12px;">Tóm tắt đơn hàng</h2>
                <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                    <span>Tổng số lượng:</span>
                    <strong>{{ $cart->totalQuantity }}</strong>
                </div>
                <div style="display: flex; justify-content: space-between; font-size: 18px; padding-top: 10px; border-top: 1px solid var(--color-border); margin-bottom: 16px;">
                    <span>Tạm tính:</span>
                    <strong class="price">{{ number_format((float) $cart->subtotal, 0, ',', '.') }} ₫</strong>
                </div>
                @if (auth('customer')->check())
                    <x-storefront.button :href="route('checkout.index')" variant="primary" style="width: 100%; text-align: center;">Tiến hành thanh toán</x-storefront.button>
                @else
                    <x-storefront.button :href="route('login')" variant="primary" style="width: 100%; text-align: center;">Đăng nhập để đặt hàng</x-storefront.button>
                @endif
            </aside>
        </div>
    @endif
</x-layouts.storefront>
