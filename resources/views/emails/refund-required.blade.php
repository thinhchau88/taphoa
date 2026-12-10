@extends('emails._layout')
@section('content')
    <p style="font-size:15px;">Cần hoàn tiền cho đơn hàng.</p>
    @include('emails._order-summary')
    <p>Mã hoàn tiền: {{ $data["refund_code"] ?? "" }} — Số tiền: {{ $data["refund_amount"] ?? "" }}</p>
    @if (!empty($data["admin_url"]))<p><a href="{{ $data["admin_url"] }}">Xem đơn trong trang quản trị</a></p>@endif
@endsection
