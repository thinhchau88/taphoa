<x-layouts.admin title="Nhóm khách hàng" :breadcrumbs="[['label' => 'Bán hàng'], ['label' => 'Nhóm khách hàng']]">
    <div class="row row-cards">
        @if (auth('admin')->user()?->can('customers.manage'))
            <div class="col-md-4">
                <x-admin.card title="Tạo nhóm khách hàng mới">
                    <form method="post" action="{{ route('admin.customer-groups.store') }}">
                        @csrf
                        <x-admin.input name="code" label="Mã nhóm" required placeholder="VIP" />
                        <x-admin.input name="name" label="Tên nhóm" required placeholder="Khách VIP" />
                        <x-admin.input name="description" label="Mô tả" />
                        <div class="mb-3">
                            <label class="form-label required" for="default_price_list_id">Bảng giá mặc định</label>
                            <select name="default_price_list_id" id="default_price_list_id" class="form-select" required>
                                @foreach ($priceLists as $list)
                                    <option value="{{ $list->id }}">{{ $list->name }} ({{ $list->code }})</option>
                                @endforeach
                            </select>
                        </div>
                        <x-admin.button type="submit" variant="primary">Tạo nhóm</x-admin.button>
                    </form>
                </x-admin.card>
            </div>
        @endif

        <div class="col-md-8">
            <x-admin.card title="Danh sách nhóm khách hàng">
                <x-admin.table>
                    <thead>
                        <tr>
                            <th>Mã</th>
                            <th>Tên nhóm</th>
                            <th>Bảng giá mặc định</th>
                            <th>Mặc định đăng ký</th>
                            @if (auth('admin')->user()?->can('customers.manage'))
                                <th>Cập nhật</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($groups as $group)
                            @php
                                $listName = collect($priceLists)->firstWhere('id', $group->defaultPriceListId)?->name ?? '—';
                            @endphp
                            <tr>
                                <td><code>{{ $group->code }}</code></td>
                                <td class="fw-semibold">{{ $group->name }}</td>
                                <td>{{ $listName }}</td>
                                <td>
                                    @if ($group->isRegistrationDefault)
                                        <span class="badge bg-green-lt">Mặc định</span>
                                    @else
                                        —
                                    @endif
                                </td>
                                @if (auth('admin')->user()?->can('customers.manage'))
                                    <td>
                                        <form method="post" action="{{ route('admin.customer-groups.update', $group->id) }}" class="d-flex gap-1 align-items-center">
                                            @csrf @method('PUT')
                                            <input type="text" name="name" value="{{ $group->name }}" class="form-control form-control-sm" required>
                                            <select name="default_price_list_id" class="form-select form-select-sm">
                                                @foreach ($priceLists as $list)
                                                    <option value="{{ $list->id }}" @selected($list->id === $group->defaultPriceListId)>{{ $list->code }}</option>
                                                @endforeach
                                            </select>
                                            <input type="hidden" name="is_active" value="1">
                                            <x-admin.button type="submit" variant="outline" size="sm">Lưu</x-admin.button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </x-admin.table>
            </x-admin.card>
        </div>
    </div>
</x-layouts.admin>
