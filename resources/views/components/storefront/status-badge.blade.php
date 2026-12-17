@props(['variant' => 'secondary', 'label' => ''])

@php
    $class = match ($variant) {
        'success' => 'badge--success',
        'danger' => 'badge--danger-soft',
        'warning' => 'badge--warning',
        'info' => 'badge--info',
        'primary' => 'badge--primary',
        default => 'badge--muted',
    };
@endphp

<span {{ $attributes->merge(['class' => 'badge '.$class]) }}>{{ $label ?: $slot }}</span>
