{{-- Checkbox, radio or switch with its label. type: checkbox | radio; switch renders a toggle. --}}
@props(['name', 'label', 'value' => '1', 'checked' => false, 'type' => 'checkbox', 'switch' => false, 'id' => null])

@php
    $id = $id ?? 'field-'.str_replace(['[', ']', '.'], '-', $name).'-'.$value;
@endphp
<label class="form-check {{ $switch ? 'form-switch' : '' }}" for="{{ $id }}">
    <input class="form-check-input" id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" value="{{ $value }}" @checked($checked) {{ $attributes }}>
    <span class="form-check-label">{{ $label }}</span>
</label>
