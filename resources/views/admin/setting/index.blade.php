@php
    $groupLabels = [
        'store' => 'Thông tin cửa hàng', 'order' => 'Đơn hàng', 'shipping' => 'Giao hàng',
        'inventory' => 'Kho hàng', 'receipt' => 'Hóa đơn',
    ];
    $canManage = auth('admin')->user()?->can('setting.manage');
@endphp
<x-layouts.admin title="Cài đặt" :breadcrumbs="[['label' => 'Hệ thống'], ['label' => 'Cài đặt']]">
    <form method="post" action="{{ route('admin.settings.update') }}">
        @csrf
        @method('PUT')
        @foreach ($groups as $group => $items)
            <x-admin.card :title="$groupLabels[$group] ?? ucfirst($group)" class="mb-3">
                @foreach ($items as $item)
                    <div class="mb-3 row">
                        <label class="col-md-4 col-form-label" for="setting-{{ $item->id }}">
                            <code>{{ $item->group }}.{{ $item->key }}</code>
                            @if ($item->description)
                                <div class="small text-secondary">{{ $item->description }}</div>
                            @endif
                        </label>
                        <div class="col-md-8">
                            @if ($item->type === 'BOOL')
                                <input type="hidden" name="settings[{{ $item->id }}]" value="0">
                                <label class="form-check form-switch">
                                    <input id="setting-{{ $item->id }}" class="form-check-input" type="checkbox" name="settings[{{ $item->id }}]" value="1" @checked($item->value === '1') @disabled(! $canManage)>
                                </label>
                            @else
                                <input id="setting-{{ $item->id }}" type="{{ in_array($item->type, ['INT', 'DECIMAL'], true) ? 'number' : 'text' }}" @if ($item->type === 'DECIMAL') step="0.01" @endif min="0"
                                       name="settings[{{ $item->id }}]" value="{{ old('settings.'.$item->id, $item->value) }}" class="form-control" @disabled(! $canManage)>
                            @endif
                            @error('settings.'.$item->id)<div class="text-danger small">{{ $message }}</div>@enderror
                        </div>
                    </div>
                @endforeach
            </x-admin.card>
        @endforeach
        @if ($canManage)
            <x-admin.button type="submit" variant="primary">Lưu cài đặt</x-admin.button>
        @endif
    </form>
</x-layouts.admin>
