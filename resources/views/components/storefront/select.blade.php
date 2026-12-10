{{-- Select box. :options="['value' => 'Label', ...]" --}}
@props(['name', 'label' => null, 'options' => [], 'value' => null, 'required' => false, 'placeholder' => null, 'hint' => null, 'id' => null])

@php
    $id = $id ?? 'field-'.str_replace(['[', ']', '.'], '-', $name);
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $hasError = $errors->has($errorKey);
    $selected = (string) old($errorKey, $value);
@endphp
<div class="field">
    @if ($label)
        <label class="field__label" for="{{ $id }}">{{ $label }} @if ($required)<span class="field__required" aria-hidden="true">*</span>@endif</label>
    @endif
    <select id="{{ $id }}" name="{{ $name }}" @if ($required) required @endif {{ $attributes->class(['field__control', 'is-invalid' => $hasError]) }}>
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected($selected === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>
    @if ($hint && ! $hasError)
        <div class="field__hint">{{ $hint }}</div>
    @endif
    @error($errorKey)
        <div class="field__error">{{ $message }}</div>
    @enderror
</div>
