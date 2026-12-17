<x-storefront.account-layout
    :title="'Đơn hàng ' . $order->code"
    :breadcrumbs="[['label' => 'Tài khoản', 'url' => route('account.index')], ['label' => 'Đơn hàng', 'url' => route('account.orders.index')], ['label' => $order->code]]"
    active="orders"
>
    <div class="panel" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div>
            <h1 style="margin: 0 0 8px; font-size: 1.5rem;">Đơn hàng <code>{{ $order->code }}</code></h1>
            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px; font-size: 13px;">
                <span class="text-muted">Trạng thái:</span>
                <x-storefront.status-badge :variant="$order->status->badgeVariant()" :label="$order->status->label()" />
                <span class="text-muted" style="margin-left: 4px;">Thanh toán:</span>
                <x-storefront.status-badge :variant="$order->paymentStatus->badgeVariant()" :label="$order->paymentStatus->label()" />
            </div>
        </div>
        @if ($order->status->value === 'PENDING')
            <form method="POST" action="{{ route('account.orders.cancel', $order->id) }}" style="display: flex; gap: 8px;">
                @csrf
                <input type="text" name="reason" placeholder="Lý do hủy..." style="padding: 6px 10px; border: 1px solid var(--color-border); border-radius: var(--radius-sm);">
                <x-storefront.button type="submit" variant="outline" style="color: var(--color-danger);">Hủy đơn hàng</x-storefront.button>
            </form>
        @endif
    </div>

    @if ($bankTransfer)
        <div class="panel">
            <h2 style="font-size: 18px; margin-bottom: 10px;">Thông tin chuyển khoản</h2>
            <div style="display: grid; gap: 4px; font-size: 14px;">
                <div>Ngân hàng: <strong>{{ $bankTransfer->bankName }}</strong></div>
                <div>Số tài khoản: <strong>{{ $bankTransfer->accountNumber }}</strong></div>
                <div>Chủ tài khoản: <strong>{{ $bankTransfer->accountName }}</strong></div>
                <div>Số tiền: <strong>@money($bankTransfer->amountDue)</strong></div>
                <div>Nội dung chuyển khoản (bắt buộc): <strong><code>{{ $bankTransfer->reference }}</code></strong></div>
            </div>
            <p class="text-muted" style="font-size: 13px; margin: 8px 0 0;">Đơn hàng được ghi nhận đã thanh toán sau khi cửa hàng đối chiếu và xác nhận đã nhận tiền; có thể mất một thời gian.</p>
        </div>
    @endif

    <div class="panel">
        <h2 style="font-size: 18px; margin-bottom: 10px;">Sản phẩm</h2>
        <x-storefront.table>
            <thead>
                <tr>
                    <th>Sản phẩm</th>
                    <th>Đơn vị</th>
                    <th>SL</th>
                    <th>Đơn giá</th>
                    <th>Thành tiền</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->items as $item)
                    <tr>
                        <td>{{ $item->productName }}</td>
                        <td>{{ $item->unitName }}</td>
                        <td>{{ $item->quantity }}</td>
                        <td>{{ number_format((float) $item->unitPrice, 0, ',', '.') }} ₫</td>
                        <td style="font-weight: 700;">{{ number_format((float) $item->netAmount, 0, ',', '.') }} ₫</td>
                    </tr>
                @endforeach
            </tbody>
        </x-storefront.table>
        <div style="text-align: right; margin-top: 12px;">
            <div>Tổng cộng: <strong class="price">{{ number_format((float) $order->grandTotal, 0, ',', '.') }} ₫</strong></div>
            <div class="text-muted" style="font-size: 13px;">Đã thanh toán: {{ number_format((float) $order->paidAmount, 0, ',', '.') }} ₫</div>
        </div>
    </div>

    <div class="panel">
        <h2 style="font-size: 18px; margin-bottom: 10px;">Lịch sử thanh toán</h2>
        @if (count($orderPayments) === 0)
            <p class="text-muted">Chưa có giao dịch thanh toán nào.</p>
        @else
            <x-storefront.table>
                <thead>
                    <tr>
                        <th>Mã phiếu</th>
                        <th>Phương thức</th>
                        <th>Số tiền</th>
                        <th>Trạng thái</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orderPayments as $p)
                        <tr>
                            <td><code>{{ $p->code }}</code></td>
                            <td>{{ $p->paymentMethodCode }}</td>
                            <td>{{ number_format((float) $p->amount, 0, ',', '.') }} ₫</td>
                            <td>
                                <x-storefront.status-badge :variant="$p->status->badgeVariant()" :label="$p->status->label()" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-storefront.table>
        @endif
    </div>
</x-storefront.account-layout>
