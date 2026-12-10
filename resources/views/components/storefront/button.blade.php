{{-- Button or link styled as a button. variant: primary | secondary | dark | outline | danger. Pass href to render a link. --}}
@props(['variant' => 'primary', 'size' => null, 'block' => false, 'href' => null, 'type' => 'button', 'icon' => null])

@php
    $classes = ['btn', 'btn--'.$variant, 'btn--sm' => $size === 'sm', 'btn--block' => $block];
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        @if ($icon)<i class="ti {{ $icon }}" aria-hidden="true"></i>@endif
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>
        @if ($icon)<i class="ti {{ $icon }}" aria-hidden="true"></i>@endif
        {{ $slot }}
    </button>
@endif
