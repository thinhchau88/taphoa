{{-- Multi-line text field. --}}
@props(['name', 'label' => null, 'value' => null, 'required' => false, 'rows' => 4, 'hint' => null, 'id' => null])

@php
    $id = $id ?? 'field-'.str_replace(['[', ']', '.'], '-', $name);
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $hasError = $errors->has($errorKey);
@endphp
<div class="field">
    @if ($label)
        <label class="field__label" for="{{ $id }}">{{ $label }} @if ($required)<span class="field__required" aria-hidden="true">*</span>@endif</label>
    @endif
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" @if ($required) required @endif {{ $attributes->class(['field__control', 'is-invalid' => $hasError]) }}>{{ old($errorKey, $value) }}</textarea>
    @if ($hint && ! $hasError)
        <div class="field__hint">{{ $hint }}</div>
    @endif
    @error($errorKey)
        <div class="field__error">{{ $message }}</div>
    @enderror
</div>
