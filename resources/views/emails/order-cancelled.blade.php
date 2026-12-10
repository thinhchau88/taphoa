@extends('emails._layout')
@section('content')
    <p style="font-size:15px;">Đơn hàng đã bị hủy.</p>
    @include('emails._order-summary')
    @if (!empty($data["reason"]))<p>Lý do: {{ $data["reason"] }}</p>@endif
@endsection
