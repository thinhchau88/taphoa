@extends('emails._layout')
@section('content')
    <p style="font-size:15px;">Xin chào {{ $data['customer_name'] ?? '' }}, chúng tôi đã ghi nhận khoản thanh toán công nợ.</p>
    <p>Số tiền: <strong>{{ $data['amount'] ?? '' }}</strong><br>Dư nợ còn lại: {{ $data['balance'] ?? '' }}<br>Thời gian: {{ $data['date'] ?? '' }}</p>
@endsection
