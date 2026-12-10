<table cellpadding="6" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:14px;">
    <tr><td style="color:#666;">Mã đơn</td><td><strong>{{ $data['order_code'] ?? '' }}</strong></td></tr>
    <tr><td style="color:#666;">Khách hàng</td><td>{{ $data['customer_name'] ?? '' }}@if (!empty($data['customer_phone'])) ({{ $data['customer_phone'] }})@endif</td></tr>
    <tr><td style="color:#666;">Tổng tiền</td><td>{{ $data['amount'] ?? '' }}</td></tr>
    <tr><td style="color:#666;">Trạng thái</td><td>{{ $data['status'] ?? '' }}</td></tr>
    <tr><td style="color:#666;">Thời gian</td><td>{{ $data['date'] ?? '' }}</td></tr>
</table>
