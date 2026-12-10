@extends('emails._layout')
@section('content')
    <p style="font-size:15px;">Thanh toán đã được xác nhận.</p>
    @include('emails._order-summary')
    <p>Phương thức: {{ $data["payment_method"] ?? "" }} — Mã thanh toán: {{ $data["payment_code"] ?? "" }}</p>
@endsection
