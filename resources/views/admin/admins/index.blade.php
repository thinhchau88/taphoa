<x-layouts.admin title="Nhân viên & phân quyền" :breadcrumbs="[['label' => 'Hệ thống'], ['label' => 'Nhân viên']]">
    <x-slot:actions>
        @if (auth('admin')->user()?->can('role.view'))
            <x-admin.button :href="route('admin.roles.index')" variant="outline" icon="ti-shield-check">Vai trò & Quyền</x-admin.button>
        @endif
        @if (auth('admin')->user()?->can('admin.create'))
            <x-admin.button :href="route('admin.admins.create')" variant="primary" icon="ti-plus">Thêm nhân viên</x-admin.button>
        @endif
    </x-slot:actions>

    <x-admin.card>
        <x-admin.table>
            <thead>
                <tr>
                    <th>Họ tên</th>
                    <th>Email / SĐT</th>
                    <th>Vai trò</th>
                    <th>Trạng thái</th>
                    <th>Đăng nhập gần nhất</th>
                    <th class="text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($admins as $item)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $item->name }}</div>
                            @if ($item->isSuperAdmin)
                                <span class="badge bg-purple-lt">Super Admin</span>
                            @endif
                        </td>
                        <td>
                            <div>{{ $item->email }}</div>
                            @if ($item->phone)
                                <div class="text-secondary small">{{ $item->phone }}</div>
                            @endif
                        </td>
                        <td>
                            @if ($item->isSuperAdmin)
                                <span class="text-secondary small">Toàn quyền</span>
                            @else
                                @forelse ($item->roles as $role)
                                    <span class="badge bg-teal-lt me-1">{{ $role->name }}</span>
                                @empty
                                    <span class="text-secondary small">Chưa gán</span>
                                @endforelse
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $item->status->value === 'ACTIVE' ? 'bg-green-lt' : 'bg-red-lt' }}">
                                {{ $item->status->label() }}
                            </span>
                        </td>
                        <td class="text-secondary small">
                            @if ($item->lastLoginAt)
                                @datetime($item->lastLoginAt)
                            @else
                                —
                            @endif
                        </td>
                        <td class="text-end">
                            @if (auth('admin')->user()?->can('admin.update') && (! $item->isSuperAdmin || auth('admin')->user()?->isSuperAdmin()))
                                <x-admin.button :href="route('admin.admins.edit', $item->id)" variant="outline" size="sm">Sửa</x-admin.button>
                            @endif
                            @if (! $item->isSuperAdmin && auth('admin')->id() !== $item->id && auth('admin')->user()?->can('admin.update'))
                                <form method="post" action="{{ route('admin.admins.toggle-status', $item->id) }}" class="d-inline">
                                    @csrf
                                    <x-admin.button type="submit" :variant="$item->status->value === 'ACTIVE' ? 'danger' : 'secondary'" size="sm">
                                        {{ $item->status->value === 'ACTIVE' ? 'Khóa' : 'Mở khóa' }}
                                    </x-admin.button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
