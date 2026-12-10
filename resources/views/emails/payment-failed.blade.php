@extends('emails._layout')
@section('content')
    <p style="font-size:15px;">Thanh toán không thành công. Vui lòng thử lại hoặc chọn phương thức khác.</p>
    @include('emails._order-summary')
    <p>Phương thức: {{ $data["payment_method"] ?? "" }}</p>
    @if (!empty($data["track_url"]))<p><a href="{{ $data["track_url"] }}">Tra cứu đơn hàng</a></p>@endif
@endsection
