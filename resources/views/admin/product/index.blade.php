@php
    $mediaDisk = Storage::disk(config('filesystems.media_disk', 'public'));
    $canUpdateProducts = auth('admin')->user()?->can('products.update') ?? false;
@endphp
<x-layouts.admin title="Sản phẩm" :breadcrumbs="[['label' => 'Hàng hóa'], ['label' => 'Sản phẩm']]">
    <x-slot:actions>
        @if (auth('admin')->user()?->can('products.create'))
            <x-admin.button :href="route('admin.products.create')" variant="primary" icon="ti-plus">Thêm sản phẩm</x-admin.button>
        @endif
    </x-slot:actions>

    <x-admin.card>
        <form method="get" action="{{ route('admin.products.index') }}" class="row g-2 mb-3">
            <div class="col-md-4">
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Tìm tên, SKU, mã vạch...">
            </div>
            <div class="col-md-3">
                <select name="category_id" class="form-select">
                    <option value="">Tất cả danh mục</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->id }}" @selected(($filters['category_id'] ?? null) === $cat->id)>
                            {{ str_repeat('— ', $cat->depth) }}{{ $cat->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="brand_id" class="form-select">
                    <option value="">Tất cả thương hiệu</option>
                    @foreach ($brands as $brand)
                        <option value="{{ $brand->id }}" @selected(($filters['brand_id'] ?? null) === $brand->id)>{{ $brand->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select">
                    <option value="">Tất cả trạng thái</option>
                    <option value="ACTIVE" @selected(($filters['status'] ?? '') === 'ACTIVE')>Đang bán</option>
                    <option value="DRAFT" @selected(($filters['status'] ?? '') === 'DRAFT')>Nháp</option>
                    <option value="INACTIVE" @selected(($filters['status'] ?? '') === 'INACTIVE')>Ngừng bán</option>
                </select>
            </div>
            <div class="col-auto">
                <x-admin.button type="submit" variant="primary" icon="ti-search">Lọc</x-admin.button>
            </div>
        </form>

        <x-admin.table>
            <thead>
                <tr>
                    <th>Sản phẩm</th>
                    <th>Danh mục / Thương hiệu</th>
                    <th>Biến thể</th>
                    <th>Tồn kho</th>
                    <th>Trạng thái</th>
                    <th class="text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($products as $product)
                    @php
                        $primaryImagePath = $product->primaryImagePath();
                        $stockLines = [];
                        $totalOnHand = 0;
                        $totalReserved = 0;
                        foreach ($product->variants as $variant) {
                            $variantPrefix = count($product->variants) > 1 && $variant->name ? $variant->name.' · ' : '';
                            foreach ($variant->units as $unit) {
                                $st = $stocksByUnit[$unit->id] ?? null;
                                $onHand = $st?->onHandQuantity ?? 0;
                                $reserved = $st?->reservedQuantity ?? 0;
                                $totalOnHand += $onHand;
                                $totalReserved += $reserved;
                                if ($onHand > 0 || $reserved > 0) {
                                    $stockLines[] = [
                                        'label' => $variantPrefix.$unit->unitName,
                                        'onHand' => $onHand,
                                        'reserved' => $reserved,
                                    ];
                                }
                            }
                        }
                    @endphp
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <span class="avatar avatar-sm rounded border bg-light flex-shrink-0 overflow-hidden" style="width: 40px; height: 40px;">
                                    @if ($primaryImagePath)
                                        <img
                                            src="{{ $mediaDisk->url($primaryImagePath) }}"
                                            alt="{{ $product->name }}"
                                            style="width: 100%; height: 100%; object-fit: cover;"
                                            loading="lazy"
                                        >
                                    @else
                                        <i class="ti ti-package text-secondary"></i>
                                    @endif
                                </span>
                                <div class="min-w-0">
                                    @if ($canUpdateProducts)
                                        <a href="{{ route('admin.products.edit', $product->id) }}" class="fw-semibold text-reset text-decoration-none d-block text-truncate" style="max-width: 280px;">
                                            {{ $product->name }}
                                        </a>
                                    @else
                                        <div class="fw-semibold text-truncate" style="max-width: 280px;">{{ $product->name }}</div>
                                    @endif
                                    <div class="text-secondary small"><code>{{ $product->slug }}</code></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div>{{ $product->categoryName }}</div>
                            @if ($product->brandName)
                                <div class="text-secondary small">{{ $product->brandName }}</div>
                            @endif
                        </td>
                        <td>
                            {{ count($product->variants) }} biến thể
                            @if ($product->defaultVariant())
                                <div class="text-secondary small">SKU: <code>{{ $product->defaultVariant()->sku }}</code></div>
                            @endif
                        </td>
                        <td>
                            @if ($stockLines === [])
                                <span class="badge bg-secondary-lt">Hết hàng (0)</span>
                            @else
                                <div class="d-flex flex-wrap gap-1">
                                    @foreach (array_slice($stockLines, 0, 4) as $line)
                                        <span class="badge bg-teal-lt">
                                            {{ $line['label'] }}: {{ number_format($line['onHand']) }}
                                        </span>
                                    @endforeach
                                    @if (count($stockLines) > 4)
                                        <span class="badge bg-azure-lt">+{{ count($stockLines) - 4 }} ĐV khác</span>
                                    @endif
                                </div>
                                @if ($totalReserved > 0)
                                    <div class="small text-warning mt-1">Giữ chỗ: {{ number_format($totalReserved) }}</div>
                                @endif
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $product->status->value === 'ACTIVE' ? 'bg-green-lt' : 'bg-secondary-lt' }}">
                                {{ $product->status->label() }}
                            </span>
                            @if ($product->isFeatured)
                                <span class="badge bg-yellow-lt">Nổi bật</span>
                            @endif
                        </td>
                        <td class="text-end text-nowrap">
                            @if ($canUpdateProducts)
                                <x-admin.button :href="route('admin.products.edit', $product->id)" variant="outline" size="sm">Chi tiết / Biến thể</x-admin.button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">Chưa có sản phẩm nào.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
        <div class="mt-3">{{ $products->links('pagination::bootstrap-5') }}</div>
    </x-admin.card>
</x-layouts.admin>
