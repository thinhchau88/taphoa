<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <title>Hóa đơn {{ $order->code }}</title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; color: #111; margin: 0; padding: 16px; font-size: 13px; }
        .receipt { max-width: 80mm; margin: 0 auto; }
        .center { text-align: center; }
        .right { text-align: right; }
        .bold { font-weight: 700; }
        .muted { color: #555; font-size: 12px; }
        hr { border: none; border-top: 1px dashed #666; margin: 8px 0; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 4px 0; vertical-align: top; }
        .actions { text-align: center; margin-bottom: 12px; }
        @media print {
            body { padding: 0; }
            .actions { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="actions">
        <button type="button" onclick="window.print()">In hóa đơn</button>
    </div>

    <div class="receipt">
        <div class="center">
            <div class="bold" style="font-size: 16px;">{{ $store['name'] }}</div>
            @if ($store['address'])
                <div class="muted">{{ $store['address'] }}</div>
            @endif
            @if ($store['phone'])
                <div class="muted">ĐT: {{ $store['phone'] }}</div>
            @endif
            @if ($store['tax_code'])
                <div class="muted">MST: {{ $store['tax_code'] }}</div>
            @endif
        </div>

        <hr>

        <div><span class="bold">HÓA ĐƠN BÁN LẺ</span> — <code>{{ $order->code }}</code></div>
        <div class="muted">Ngày: {{ $order->orderedAt->timezone(config('shop.display_timezone'))->format('d/m/Y H:i') }}</div>
        <div class="muted">Thu ngân: {{ $cashier_name }}</div>
        <div class="muted">Khách hàng: {{ $order->customerName }} ({{ $order->customerGroupName }})</div>

        <hr>

        <table>
            <thead>
                <tr>
                    <th align="left">Mặt hàng</th>
                    <th align="right">SL</th>
                    <th align="right">Đ.Giá</th>
                    <th align="right">T.Tiền</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->items as $item)
                    <tr>
                        <td>
                            {{ $item->productName }}
                            <div class="muted">{{ $item->unitName }}</div>
                        </td>
                        <td align="right">{{ $item->quantity }}</td>
                        <td align="right">{{ number_format((float) $item->unitPrice, 0, ',', '.') }}</td>
                        <td align="right" class="bold">{{ number_format((float) $item->netAmount, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <hr>

        <table>
            <tr>
                <td>Tạm tính:</td>
                <td align="right">{{ number_format((float) $order->itemsSubtotal, 0, ',', '.') }} ₫</td>
            </tr>
            @if ((float) $order->itemsDiscountTotal > 0 || (float) $order->orderDiscountAmount > 0)
                <tr>
                    <td>Giảm giá:</td>
                    <td align="right">-{{ number_format((float) $order->itemsDiscountTotal + (float) $order->orderDiscountAmount, 0, ',', '.') }} ₫</td>
                </tr>
            @endif
            <tr class="bold" style="font-size: 15px;">
                <td>TỔNG CỘNG:</td>
                <td align="right">{{ number_format((float) $order->grandTotal, 0, ',', '.') }} ₫</td>
            </tr>
            <tr>
                <td>Đã thanh toán:</td>
                <td align="right">{{ number_format((float) $order->paidAmount, 0, ',', '.') }} ₫</td>
            </tr>
            <tr>
                <td>Còn lại / Ghi nợ:</td>
                <td align="right">{{ number_format((float) $order->outstandingAmount(), 0, ',', '.') }} ₫</td>
            </tr>
        </table>

        @if (count($payments) > 0)
            <div class="muted" style="margin-top: 6px;">
                Hình thức:
                @foreach ($payments as $p)
                    <span>{{ $p->paymentMethodCode }} ({{ number_format((float) $p->amount, 0, ',', '.') }} ₫)@if (!$loop->last), @endif</span>
                @endforeach
            </div>
        @endif

        <hr>
        <div class="center muted">{{ $store['footer'] }}</div>
    </div>
</body>
</html>
