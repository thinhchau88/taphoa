@extends('emails._layout')
@section('content')
    <p style="font-size:15px;">Cảnh báo tồn kho ngày {{ $data['date'] ?? '' }}</p>
    <h4>Sắp hết hàng (≤ {{ $data['threshold'] ?? '' }})</h4>
    @forelse (($data['low_stock'] ?? []) as $row)
        <div>• {{ $row['name'] }}: {{ $row['available'] }}</div>
    @empty
        <div>Không có.</div>
    @endforelse
    <h4>Đã hết hạn</h4>
    @forelse (($data['expired'] ?? []) as $row)
        <div>• {{ $row['name'] }} (lô {{ $row['batch'] }}, HSD {{ $row['expires_on'] }}): {{ $row['quantity'] }}</div>
    @empty
        <div>Không có.</div>
    @endforelse
    <h4>Sắp hết hạn (≤ {{ $data['days'] ?? '' }} ngày)</h4>
    @forelse (($data['near_expiry'] ?? []) as $row)
        <div>• {{ $row['name'] }} (lô {{ $row['batch'] }}, HSD {{ $row['expires_on'] }}): {{ $row['quantity'] }}</div>
    @empty
        <div>Không có.</div>
    @endforelse
@endsection
