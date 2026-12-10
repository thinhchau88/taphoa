<x-layouts.admin title="Bảng giá" :breadcrumbs="[['label' => 'Hàng hóa'], ['label' => 'Bảng giá']]">
    <div class="row row-cards">
        @if (auth('admin')->user()?->can('pricing.manage'))
            <div class="col-md-4">
                <x-admin.card title="Tạo bảng giá mới">
                    <form method="post" action="{{ route('admin.price-lists.store') }}">
                        @csrf
                        <x-admin.input name="code" label="Mã bảng giá" required placeholder="VIP_2026" />
                        <x-admin.input name="name" label="Tên bảng giá" required placeholder="Bảng giá khách VIP" />
                        <x-admin.textarea name="description" label="Mô tả" />
                        <x-admin.input name="starts_at" type="datetime-local" label="Hiệu lực từ" />
                        <x-admin.input name="ends_at" type="datetime-local" label="Hiệu lực đến" />
                        <x-admin.checkbox name="is_active" label="Đang hoạt động" :checked="true" />
                        <div class="mt-3">
                            <x-admin.button type="submit" variant="primary">Tạo bảng giá</x-admin.button>
                        </div>
                    </form>
                </x-admin.card>
            </div>
        @endif

        <div class="col-md-8">
            <x-admin.card title="Danh sách bảng giá">
                <x-admin.table>
                    <thead>
                        <tr>
                            <th>Mã</th>
                            <th>Tên bảng giá</th>
                            <th>Hiệu lực</th>
                            <th>Trạng thái</th>
                            <th class="text-end">Quản lý giá</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($priceLists as $list)
                            <tr>
                                <td><code>{{ $list->code }}</code></td>
                                <td>
                                    <span class="fw-semibold">{{ $list->name }}</span>
                                    @if ($list->isBase)
                                        <span class="badge bg-teal-lt ms-1">Cơ sở</span>
                                    @endif
                                </td>
                                <td class="small text-secondary">
                                    @if ($list->startsAt || $list->endsAt)
                                        {{ $list->startsAt ? app(\App\Shared\Support\BusinessTime::class)->formatDateTime($list->startsAt, 'd/m/Y H:i') : '—' }} → {{ $list->endsAt ? app(\App\Shared\Support\BusinessTime::class)->formatDateTime($list->endsAt, 'd/m/Y H:i') : 'Không giới hạn' }}
                                    @else
                                        Không giới hạn
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $list->isActive ? 'bg-green-lt' : 'bg-red-lt' }}">
                                        {{ $list->isActive ? 'Hoạt động' : 'Tạm ngưng' }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    <x-admin.button :href="route('admin.price-lists.edit', $list->id)" variant="outline" size="sm">Chi tiết giá</x-admin.button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-admin.table>
            </x-admin.card>
        </div>
    </div>
</x-layouts.admin>
