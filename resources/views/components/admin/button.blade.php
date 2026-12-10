{{-- Button or link styled as a button. variant: primary | secondary | danger | outline | ghost. Pass href to render a link. --}}
@props(['variant' => 'primary', 'size' => null, 'href' => null, 'type' => 'button', 'icon' => null])

@php
    $variants = ['primary' => 'btn-primary', 'secondary' => 'btn-secondary', 'danger' => 'btn-danger', 'outline' => 'btn-outline-primary', 'ghost' => 'btn-ghost-secondary'];
    $classes = ['btn', $variants[$variant] ?? 'btn-primary', 'btn-sm' => $size === 'sm'];
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        @if ($icon)<i class="ti {{ $icon }} me-1" aria-hidden="true"></i>@endif
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>
        @if ($icon)<i class="ti {{ $icon }} me-1" aria-hidden="true"></i>@endif
        {{ $slot }}
    </button>
@endif
