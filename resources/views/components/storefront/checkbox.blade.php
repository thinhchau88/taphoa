{{-- Checkbox or radio with its label. type: checkbox | radio. --}}
@props(['name', 'label', 'value' => '1', 'checked' => false, 'type' => 'checkbox', 'id' => null])

@php
    $id = $id ?? 'field-'.str_replace(['[', ']', '.'], '-', $name).'-'.$value;
@endphp
<label class="check" for="{{ $id }}">
    <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" value="{{ $value }}" @checked($checked) {{ $attributes }}>
    <span>{{ $label }}</span>
</label>
