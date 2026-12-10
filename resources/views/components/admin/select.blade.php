{{-- Select box. :options="['value' => 'Label', ...]" --}}
@props(['name', 'label' => null, 'options' => [], 'value' => null, 'required' => false, 'placeholder' => null, 'hint' => null, 'id' => null])

@php
    $id = $id ?? 'field-'.str_replace(['[', ']', '.'], '-', $name);
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $hasError = $errors->has($errorKey);
    $selected = (string) old($errorKey, $value);
@endphp
<div class="mb-3">
    @if ($label)
        <label class="form-label {{ $required ? 'required' : '' }}" for="{{ $id }}">{{ $label }}</label>
    @endif
    <select id="{{ $id }}" name="{{ $name }}" @if ($required) required @endif {{ $attributes->class(['form-select', 'is-invalid' => $hasError]) }}>
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected($selected === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>
    @error($errorKey)
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
    @if ($hint)
        <small class="form-hint">{{ $hint }}</small>
    @endif
</div>
