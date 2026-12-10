{{-- Text-like input with label, old value, hint and validation message. --}}
@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'required' => false, 'hint' => null, 'id' => null])

@php
    $id = $id ?? 'field-'.str_replace(['[', ']', '.'], '-', $name);
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $hasError = $errors->has($errorKey);
@endphp
<div class="field">
    @if ($label)
        <label class="field__label" for="{{ $id }}">{{ $label }} @if ($required)<span class="field__required" aria-hidden="true">*</span>@endif</label>
    @endif
    <input
        id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
        @if ($type !== 'password') value="{{ old($errorKey, $value) }}" @endif
        @if ($required) required @endif
        @if ($hasError) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
        {{ $attributes->class(['field__control', 'is-invalid' => $hasError]) }}>
    @if ($hint && ! $hasError)
        <div class="field__hint">{{ $hint }}</div>
    @endif
    @error($errorKey)
        <div class="field__error" id="{{ $id }}-error">{{ $message }}</div>
    @enderror
</div>
