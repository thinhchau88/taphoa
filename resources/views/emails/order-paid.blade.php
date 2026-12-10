@extends('emails._layout')
@section('content')
    <p style="font-size:15px;">Đơn hàng đã được thanh toán thành công.</p>
    @include('emails._order-summary')
    @if (!empty($data["admin_url"]))<p><a href="{{ $data["admin_url"] }}">Xem đơn trong trang quản trị</a></p>@endif
    @if (!empty($data["track_url"]))<p><a href="{{ $data["track_url"] }}">Tra cứu đơn hàng</a></p>@endif
@endsection
