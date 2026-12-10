<x-layouts.admin title="Banner" :breadcrumbs="[['label' => 'Nội dung'], ['label' => 'Banner']]">
    <x-slot:actions>
        @if (auth('admin')->user()?->can('slider.manage'))
            <x-admin.button :href="route('admin.banners.create')" variant="primary" icon="ti-plus">Thêm banner</x-admin.button>
        @endif
    </x-slot:actions>

    @include('admin.slider._tabs', ['active' => 'banners'])

    <x-admin.card>
        <x-admin.table>
            <thead>
                <tr><th>Vị trí</th><th>Thứ tự</th><th>Ảnh</th><th>Tiêu đề</th><th>Liên kết</th><th>Thời gian hiển thị</th><th>Trạng thái</th><th class="text-end">Thao tác</th></tr>
            </thead>
            <tbody>
                @forelse ($banners as $item)
                    <tr>
                        <td><span class="badge bg-azure-lt">{{ $item->position }}</span></td><td>{{ $item->sortOrder }}</td>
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
                                <x-admin.button :href="route('admin.banners.edit', $item->id)" variant="outline" size="sm">Sửa</x-admin.button>
                                <form method="post" action="{{ route('admin.banners.destroy', $item->id) }}" class="d-inline" onsubmit="return confirm('Xóa banner này?')">
                                    @csrf @method('DELETE')
                                    <x-admin.button type="submit" variant="danger" size="sm">Xóa</x-admin.button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-secondary py-4">Chưa có banner nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
