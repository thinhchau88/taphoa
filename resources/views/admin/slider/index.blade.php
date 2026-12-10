<x-layouts.admin title="Slider" :breadcrumbs="[['label' => 'Nội dung'], ['label' => 'Slider']]">
    <x-slot:actions>
        @if (auth('admin')->user()?->can('slider.manage'))
            <x-admin.button :href="route('admin.sliders.create')" variant="primary" icon="ti-plus">Thêm slider</x-admin.button>
        @endif
    </x-slot:actions>

    @include('admin.slider._tabs', ['active' => 'sliders'])

    <x-admin.card>
        <x-admin.table>
            <thead>
                <tr><th>Thứ tự</th><th>Ảnh</th><th>Tiêu đề</th><th>Liên kết</th><th>Thời gian hiển thị</th><th>Trạng thái</th><th class="text-end">Thao tác</th></tr>
            </thead>
            <tbody>
                @forelse ($sliders as $item)
                    <tr>
                        <td>{{ $item->sortOrder }}</td>
                        <td>
                            @if ($item->imagePath)
                                <img src="{{ Storage::disk(config('filesystems.media_disk', 'public'))->url($item->imagePath) }}" alt="" style="height: 40px; border-radius: 4px;">
                            @endif
                        </td>
                        <td class="fw-semibold">{{ $item->title }}</td>
                        <td>{{ $item->linkUrl ?? '—' }}</td>
                        <td class="text-secondary">
                            {{ $item->startsAt ? $item->startsAt->setTimezone(config('shop.display_timezone'))->format('d/m/Y H:i') : 'Ngay' }}
                            → {{ $item->endsAt ? $item->endsAt->setTimezone(config('shop.display_timezone'))->format('d/m/Y H:i') : 'Không giới hạn' }}
                        </td>
                        <td>@include('admin.slider._status', ['item' => $item, 'now' => $now])</td>
                        <td class="text-end">
                            @if (auth('admin')->user()?->can('slider.manage'))
                                <x-admin.button :href="route('admin.sliders.edit', $item->id)" variant="outline" size="sm">Sửa</x-admin.button>
                                <form method="post" action="{{ route('admin.sliders.destroy', $item->id) }}" class="d-inline" onsubmit="return confirm('Xóa slider này?')">
                                    @csrf @method('DELETE')
                                    <x-admin.button type="submit" variant="danger" size="sm">Xóa</x-admin.button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-secondary py-4">Chưa có slider nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
