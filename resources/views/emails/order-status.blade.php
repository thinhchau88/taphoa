@extends('emails._layout')
@section('content')
    <p style="font-size:15px;">Trạng thái đơn hàng đã được cập nhật.</p>
    @include('emails._order-summary')
    @if (!empty($data["track_url"]))<p><a href="{{ $data["track_url"] }}">Tra cứu đơn hàng</a></p>@endif
@endsection
