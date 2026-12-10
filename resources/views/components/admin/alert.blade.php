{{-- Message box. type: success | error | warning | info. --}}
@props(['type' => 'info', 'dismissible' => false, 'title' => null])

@php
    $map = [
        'success' => ['class' => 'alert-success', 'icon' => 'ti-circle-check'],
        'error' => ['class' => 'alert-danger', 'icon' => 'ti-alert-circle'],
        'warning' => ['class' => 'alert-warning', 'icon' => 'ti-alert-triangle'],
        'info' => ['class' => 'alert-info', 'icon' => 'ti-info-circle'],
    ];
    $style = $map[$type] ?? $map['info'];
@endphp
<div {{ $attributes->class(['alert', $style['class'], 'alert-dismissible' => $dismissible]) }} role="alert">
    <div class="d-flex">
        <div class="me-2"><i class="ti {{ $style['icon'] }} fs-2" aria-hidden="true"></i></div>
        <div>
            @if ($title)
                <h4 class="alert-title">{{ $title }}</h4>
            @endif
            <div>{{ $slot }}</div>
        </div>
    </div>
    @if ($dismissible)
        <a class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></a>
    @endif
</div>
