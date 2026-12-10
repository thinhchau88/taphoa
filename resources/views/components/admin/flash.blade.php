{{-- Shows session flash messages (success, error, warning, info) and the list of validation errors. --}}
@foreach (['success', 'error', 'warning', 'info'] as $type)
    @if (session()->has($type))
        <x-admin.alert :type="$type" dismissible>{{ session($type) }}</x-admin.alert>
    @endif
@endforeach

@if (isset($errors) && $errors->any())
    <x-admin.alert type="error" title="Vui lòng kiểm tra lại thông tin đã nhập">
        <ul class="mb-0">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </x-admin.alert>
@endif
