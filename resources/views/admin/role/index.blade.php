<x-layouts.admin title="Vai trò & Phân quyền" :breadcrumbs="[['label' => 'Nhân viên', 'url' => route('admin.admins.index')], ['label' => 'Vai trò & Quyền']]">
    <x-slot:actions>
        @if (auth('admin')->user()?->can('role.manage'))
            <x-admin.button :href="route('admin.roles.create')" variant="primary" icon="ti-plus">Tạo vai trò</x-admin.button>
        @endif
    </x-slot:actions>

    <x-admin.card>
        <x-admin.table>
            <thead>
                <tr>
                    <th>Mã</th>
                    <th>Tên vai trò</th>
                    <th>Mô tả</th>
                    <th>Số quyền</th>
                    <th class="text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($roles as $role)
                    <tr>
                        <td><code>{{ $role->code }}</code></td>
                        <td>
                            <span class="fw-semibold">{{ $role->name }}</span>
                            @if ($role->isSystem)
                                <span class="badge bg-azure-lt ms-1">Hệ thống</span>
                            @endif
                        </td>
                        <td class="text-secondary">{{ $role->description ?? '—' }}</td>
                        <td>{{ $role->code === 'SUPER_ADMIN' ? 'Toàn quyền' : count($role->permissionCodes) }}</td>
                        <td class="text-end">
                            @if (auth('admin')->user()?->can('role.manage') && $role->code !== 'SUPER_ADMIN')
                                <x-admin.button :href="route('admin.roles.edit', $role->id)" variant="outline" size="sm">Phân quyền</x-admin.button>
                            @endif
                            @if (auth('admin')->user()?->can('role.manage') && ! $role->isSystem)
                                <form method="post" action="{{ route('admin.roles.destroy', $role->id) }}" class="d-inline">
                                    @csrf
                                    @method('DELETE')
                                    <x-admin.button type="submit" variant="danger" size="sm">Xóa</x-admin.button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-admin.table>
    </x-admin.card>
</x-layouts.admin>
