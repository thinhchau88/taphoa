{{-- Multi-line text field. --}}
@props(['name', 'label' => null, 'value' => null, 'required' => false, 'rows' => 4, 'hint' => null, 'id' => null])

@php
    $id = $id ?? 'field-'.str_replace(['[', ']', '.'], '-', $name);
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $hasError = $errors->has($errorKey);
@endphp
<div class="mb-3">
    @if ($label)
        <label class="form-label {{ $required ? 'required' : '' }}" for="{{ $id }}">{{ $label }}</label>
    @endif
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" @if ($required) required @endif {{ $attributes->class(['form-control', 'is-invalid' => $hasError]) }}>{{ old($errorKey, $value) }}</textarea>
    @error($errorKey)
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
    @if ($hint)
        <small class="form-hint">{{ $hint }}</small>
    @endif
</div>
