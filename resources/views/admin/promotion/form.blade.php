@php
    $isEdit = $promotion !== null;
    $title = $isEdit ? 'Sửa khuyến mãi: '.$promotion->code : 'Thêm khuyến mãi';
    $dt = fn ($v) => $v ? $time->toDisplay($v)->format('Y-m-d\TH:i') : null;
    $selProducts = array_map('intval', (array) old('product_ids', $promotion?->productIds ?? []));
    $selCategories = array_map('intval', (array) old('category_ids', $promotion?->categoryIds ?? []));
    $selGroups = array_map('intval', (array) old('customer_group_ids', $promotion?->customerGroupIds ?? []));
    $allGroups = (bool) old('applies_to_all_groups', $promotion?->appliesToAllGroups ?? true);
@endphp
<x-layouts.admin :title="$title" :breadcrumbs="[['label' => 'Khuyến mãi', 'url' => route('admin.promotions.index')], ['label' => $isEdit ? 'Cập nhật' : 'Thêm mới']]">
    <x-admin.card>
        <form method="post" action="{{ $isEdit ? route('admin.promotions.update', $promotion->id) : route('admin.promotions.store') }}">
            @csrf
            @if ($isEdit) @method('PUT') @endif

            <div class="row">
                <div class="col-md-6">
                    @if ($isEdit)
                        <div class="mb-3"><label class="form-label">Mã khuyến mãi</label><div><code>{{ $promotion->code }}</code></div></div>
                    @else
                        <x-admin.input name="code" label="Mã khuyến mãi" :value="null" required />
                    @endif
                    <x-admin.input name="name" label="Tên chương trình" :value="$promotion?->name" required />
                    <x-admin.textarea name="description" label="Mô tả" :value="$promotion?->description" />
                    <x-admin.select name="scope" label="Phạm vi áp dụng" :value="$promotion?->scope->value ?? 'ORDER'" required
                        :options="collect($scopes)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()"
                        hint="Toàn đơn: tính trên mọi sản phẩm đủ điều kiện. Sản phẩm/danh mục: chỉ các dòng thuộc đối tượng chọn." />
                    <x-admin.select name="discount_type" label="Hình thức giảm" :value="$promotion?->discountType ?? 'FIXED'" required
                        :options="collect($discountTypes)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" />
                    <x-admin.input name="discount_value" type="number" step="0.01" label="Giá trị giảm (% hoặc ₫)" :value="$promotion?->discountValue" required />
                    <x-admin.input name="min_order_amount" type="number" step="1" label="Giá trị tối thiểu (₫) của phần đủ điều kiện" :value="$promotion?->minOrderAmount ?? 0" />
                </div>
                <div class="col-md-6">
                    <div class="row">
                        <div class="col-md-6"><x-admin.input name="starts_at" type="datetime-local" label="Bắt đầu" :value="$dt($promotion?->startsAt)" /></div>
                        <div class="col-md-6"><x-admin.input name="ends_at" type="datetime-local" label="Kết thúc" :value="$dt($promotion?->endsAt)" /></div>
                    </div>
                    <div class="row">
                        <div class="col-md-6"><x-admin.input name="usage_limit_total" type="number" min="1" label="Tổng số lượt dùng tối đa" :value="$promotion?->usageLimitTotal" hint="Để trống = không giới hạn" /></div>
                        <div class="col-md-6"><x-admin.input name="usage_limit_per_customer" type="number" min="1" label="Tối đa mỗi khách" :value="$promotion?->usageLimitPerCustomer" hint="Để trống = không giới hạn" /></div>
                    </div>

                    <div class="mb-3">
                        <input type="hidden" name="applies_to_all_groups" value="0">
                        <x-admin.checkbox name="applies_to_all_groups" label="Áp dụng cho mọi nhóm khách hàng" :checked="$allGroups" />
                        <div class="mt-2 ps-4">
                            @foreach ($groups as $g)
                                <x-admin.checkbox name="customer_group_ids[]" :value="(string) $g->id" :label="$g->name.' ('.$g->code.')'" :checked="in_array($g->id, $selGroups, true)" />
                            @endforeach
                        </div>
                        @error('customer_group_ids') <div class="text-danger small">{{ $message }}</div> @enderror
                    </div>

                    <input type="hidden" name="is_stackable" value="0">
                    <x-admin.checkbox name="is_stackable" label="Cho phép cộng dồn với giá sỉ / giá theo số lượng" :checked="old('is_stackable', $promotion?->isStackable ?? false)" />
                    <small class="form-hint d-block mb-3">Mặc định tắt: khuyến mãi chỉ giảm trên phần hàng mua theo giá bán lẻ cơ sở, không có bậc số lượng. Mỗi đơn chỉ dùng một mã.</small>

                    <input type="hidden" name="is_active" value="0">
                    <x-admin.checkbox name="is_active" label="Đang hoạt động" :checked="old('is_active', $promotion?->isActive ?? true)" />
                </div>
            </div>

            <div class="row mt-3">
                <div class="col-md-6">
                    <label class="form-label">Sản phẩm (khi phạm vi = Sản phẩm)</label>
                    <select name="product_ids[]" multiple size="8" class="form-select">
                        @foreach ($products as $prod)
                            <option value="{{ $prod->id }}" @selected(in_array($prod->id, $selProducts, true))>{{ $prod->name }}</option>
                        @endforeach
                    </select>
                    @error('product_ids') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">Danh mục (khi phạm vi = Danh mục; gồm cả danh mục con)</label>
                    <select name="category_ids[]" multiple size="8" class="form-select">
                        @foreach ($categories as $c)
                            <option value="{{ $c->id }}" @selected(in_array($c->id, $selCategories, true))>{{ str_repeat('— ', $c->depth) }}{{ $c->name }}</option>
                        @endforeach
                    </select>
                    @error('category_ids') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
            </div>

            <div class="d-flex gap-2 mt-3">
                <x-admin.button type="submit" variant="primary">{{ $isEdit ? 'Lưu thay đổi' : 'Tạo khuyến mãi' }}</x-admin.button>
                <x-admin.button :href="route('admin.promotions.index')" variant="secondary">Quay lại</x-admin.button>
            </div>
        </form>
    </x-admin.card>
</x-layouts.admin>
