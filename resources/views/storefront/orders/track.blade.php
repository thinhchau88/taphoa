<x-layouts.storefront title="Tra cứu đơn hàng" :breadcrumbs="[['label' => 'Tra cứu đơn hàng']]">
    <div class="panel" style="max-width: 780px; margin: 0 auto;">
        <h1 style="margin-bottom: 12px;">Tra cứu đơn hàng</h1>
        <form method="GET" action="{{ route('orders.track') }}" class="form-cols form-cols--track" style="align-items: end; margin-bottom: 20px;">
            <x-storefront.input name="code" label="Mã đơn hàng" :value="$code" placeholder="VD: ON-261209-0001" required />
            <x-storefront.input name="phone" label="Số điện thoại đặt hàng" :value="$phone" required />
            <x-storefront.button type="submit" variant="primary" style="margin-bottom: 16px;">Tra cứu</x-storefront.button>
        </form>

        @if ($notFound)
            <x-storefront.alert variant="danger">Không tìm thấy đơn hàng phù hợp với thông tin đã nhập.</x-storefront.alert>
        @elseif ($order)
            <div style="border-top: 1px solid var(--color-border); padding-top: 16px; display: grid; gap: 14px;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                    <div><strong>Mã đơn:</strong> <code>{{ $order->code }}</code></div>
                    <div style="display: flex; align-items: center; gap: 6px;">
                        <strong>Trạng thái đơn:</strong>
                        <x-storefront.status-badge :variant="$order->status->badgeVariant()" :label="$order->status->label()" />
                    </div>
                    <div style="display: flex; align-items: center; gap: 6px;">
                        <strong>Thanh toán:</strong>
                        <x-storefront.status-badge :variant="$order->paymentStatus->badgeVariant()" :label="$order->paymentStatus->label()" />
                    </div>
                </div>

                @if ($order->deliveryAddress)
                    <div class="text-muted" style="font-size: 13px;">
                        <strong>Giao tới:</strong> {{ $order->deliveryRecipientName }} ({{ $order->deliveryPhone }}) — {{ $order->deliveryAddress }}
                    </div>
                @endif

                <div>
                    <h2 style="font-size: 16px; margin-bottom: 8px;">Tiến trình đơn hàng</h2>
                    <ul style="list-style: none; padding: 0; margin: 0; display: grid; gap: 8px; font-size: 13px;">
                        @foreach ($order->statusHistories as $h)
                            @php $histStatus = \App\Modules\Order\Enums\OrderStatus::tryFrom($h->toStatus); @endphp
                            <li style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px;">
                                @if ($histStatus)
                                    <x-storefront.status-badge :variant="$histStatus->badgeVariant()" :label="$histStatus->label()" />
                                @else
                                    <x-storefront.status-badge variant="secondary" :label="$h->toStatus" />
                                @endif
                                <span class="text-muted">{{ $h->createdAt->timezone(config('shop.display_timezone'))->format('d/m/Y H:i') }}</span>
                                @if ($h->note)
                                    <span>({{ $h->note }})</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div>
                    <h2 style="font-size: 16px; margin-bottom: 8px;">Thanh toán</h2>
                    <div>Tổng đơn: <strong>{{ number_format((float) $order->grandTotal, 0, ',', '.') }} ₫</strong> | Đã thu: <strong>{{ number_format((float) $order->paidAmount, 0, ',', '.') }} ₫</strong></div>
                </div>
            </div>
        @endif
    </div>
</x-layouts.storefront>
