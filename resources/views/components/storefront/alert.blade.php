{{-- Message box. type: success | error | warning | info. --}}
@props(['type' => 'info', 'dismissible' => false])

@php
    $icons = ['success' => 'ti-circle-check', 'error' => 'ti-alert-circle', 'warning' => 'ti-alert-triangle', 'info' => 'ti-info-circle'];
    $type = array_key_exists($type, $icons) ? $type : 'info';
@endphp
<div {{ $attributes->class(['alert', 'alert--'.$type]) }} role="{{ $type === 'error' ? 'alert' : 'status' }}">
    <i class="ti {{ $icons[$type] }} alert__icon" aria-hidden="true"></i>
    <div class="alert__body">{{ $slot }}</div>
    @if ($dismissible)
        <button type="button" class="alert__close" data-alert-close aria-label="Đóng"><i class="ti ti-x" aria-hidden="true"></i></button>
    @endif
</div>
