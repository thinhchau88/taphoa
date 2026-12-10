{{-- Shows session flash messages (success, error, warning, info) and a summary when validation failed. --}}
@foreach (['success', 'error', 'warning', 'info'] as $type)
    @if (session()->has($type))
        <x-storefront.alert :type="$type" dismissible>{{ session($type) }}</x-storefront.alert>
    @endif
@endforeach

@if (isset($errors) && $errors->any())
    <x-storefront.alert type="error">Vui lòng kiểm tra lại thông tin đã nhập.</x-storefront.alert>
@endif
