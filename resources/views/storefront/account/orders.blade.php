<x-storefront.account-layout
    title="Đơn hàng của tôi"
    :breadcrumbs="[['label' => 'Tài khoản', 'url' => route('account.index')], ['label' => 'Đơn hàng']]"
    active="orders"
>
    <div class="panel">
        <h1 style="margin: 0 0 16px; font-size: 22px;">Lịch sử đơn hàng</h1>
        @if (count($orders) === 0)
            <div class="empty-state">
                <p class="text-muted">Bạn chưa có đơn hàng nào.</p>
                <x-storefront.button :href="route('products.index')" variant="primary">Mua sắm ngay</x-storefront.button>
            </div>
        @else
            <x-storefront.table>
                <thead>
                    <tr>
                        <th>Mã đơn</th>
                        <th>Ngày đặt</th>
                        <th>Tổng tiền</th>
                        <th>Trạng thái đơn</th>
                        <th>Thanh toán</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <td><code>{{ $order->code }}</code></td>
                            <td>{{ $order->orderedAt->timezone(config('shop.display_timezone'))->format('d/m/Y H:i') }}</td>
                            <td style="font-weight: 700;">{{ number_format((float) $order->grandTotal, 0, ',', '.') }} ₫</td>
                            <td>
                                <x-storefront.status-badge :variant="$order->status->badgeVariant()" :label="$order->status->label()" />
                            </td>
                            <td>
                                <x-storefront.status-badge :variant="$order->paymentStatus->badgeVariant()" :label="$order->paymentStatus->label()" />
                            </td>
                            <td><a href="{{ route('account.orders.show', $order->id) }}">Chi tiết</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </x-storefront.table>
        @endif
    </div>
</x-storefront.account-layout>
