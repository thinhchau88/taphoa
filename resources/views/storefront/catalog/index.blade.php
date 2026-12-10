<x-layouts.storefront :title="$seoTitle" :description="$seoDescription" :canonical="$canonicalUrl" :breadcrumbs="[['label' => 'Sản phẩm']]">
    <div style="display: grid; grid-template-columns: 260px 1fr; gap: 24px; align-items: start;">
        {{-- Sidebar Filters --}}
        <aside class="panel">
            <h2 style="font-size: 18px; margin-bottom: 14px;">Bộ lọc sản phẩm</h2>
            <form method="GET" action="{{ route('products.index') }}" style="display: grid; gap: 12px;">
                <div>
                    <label for="f-q" style="font-weight: 600; font-size: 13px;">Từ khóa</label>
                    <input id="f-q" type="text" name="q" value="{{ $filters['q'] }}" class="form-control" style="width: 100%; padding: 8px; border: 1px solid var(--color-border); border-radius: var(--radius-sm);">
                </div>

                <div>
                    <label for="f-cat" style="font-weight: 600; font-size: 13px;">Danh mục</label>
                    <select id="f-cat" name="category_id" style="width: 100%; padding: 8px; border: 1px solid var(--color-border); border-radius: var(--radius-sm);">
                        <option value="">Tất cả danh mục</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat->id }}" @selected($filters['category_id'] === $cat->id)>{{ str_repeat('— ', $cat->depth) }}{{ $cat->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="f-brand" style="font-weight: 600; font-size: 13px;">Thương hiệu</label>
                    <select id="f-brand" name="brand_id" style="width: 100%; padding: 8px; border: 1px solid var(--color-border); border-radius: var(--radius-sm);">
                        <option value="">Tất cả thương hiệu</option>
                        @foreach ($brands as $brand)
                            <option value="{{ $brand->id }}" @selected($filters['brand_id'] === $brand->id)>{{ $brand->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
                    <div>
                        <label for="f-pmin" style="font-weight: 600; font-size: 13px;">Giá từ</label>
                        <input id="f-pmin" type="number" name="price_min" value="{{ $filters['price_min'] }}" min="0" style="width: 100%; padding: 8px; border: 1px solid var(--color-border); border-radius: var(--radius-sm);">
                    </div>
                    <div>
                        <label for="f-pmax" style="font-weight: 600; font-size: 13px;">Giá đến</label>
                        <input id="f-pmax" type="number" name="price_max" value="{{ $filters['price_max'] }}" min="0" style="width: 100%; padding: 8px; border: 1px solid var(--color-border); border-radius: var(--radius-sm);">
                    </div>
                </div>

                @foreach ($attributes as $attr)
                    @if (count($attr->values) > 0)
                        <div>
                            <div style="font-weight: 600; font-size: 13px; margin-bottom: 4px;">{{ $attr->name }}</div>
                            @foreach ($attr->values as $val)
                                <label style="display: flex; align-items: center; gap: 6px; font-size: 13px;">
                                    <input type="checkbox" name="attrs[]" value="{{ $val->id }}" @checked(in_array($val->id, $filters['attribute_value_ids'], true))>
                                    <span>{{ $val->value }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                @endforeach

                <div>
                    <label for="f-sort" style="font-weight: 600; font-size: 13px;">Sắp xếp</label>
                    <select id="f-sort" name="sort" style="width: 100%; padding: 8px; border: 1px solid var(--color-border); border-radius: var(--radius-sm);">
                        <option value="newest" @selected($filters['sort'] === 'newest')>Mới nhất</option>
                        <option value="featured" @selected($filters['sort'] === 'featured')>Nổi bật</option>
                        <option value="price_asc" @selected($filters['sort'] === 'price_asc')>Giá tăng dần</option>
                        <option value="price_desc" @selected($filters['sort'] === 'price_desc')>Giá giảm dần</option>
                    </select>
                </div>

                <x-storefront.button type="submit" variant="primary" style="width: 100%;">Áp dụng bộ lọc</x-storefront.button>
                <a href="{{ route('products.index') }}" class="text-muted" style="text-align: center; font-size: 13px;">Xóa bộ lọc</a>
            </form>
        </aside>

        {{-- Product Grid --}}
        <div>
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
                <h1 style="margin: 0; font-size: 1.5rem;">{{ $seoTitle }}</h1>
                <span class="text-muted">{{ $catalog['total'] }} sản phẩm</span>
            </div>

            @if (count($catalog['items']) === 0)
                <div class="empty-state">
                    <div class="empty-state__icon"><i class="ti ti-search-off"></i></div>
                    <p class="text-muted">Không tìm thấy sản phẩm phù hợp với điều kiện lọc.</p>
                </div>
            @else
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 16px;">
                    @foreach ($catalog['items'] as $card)
                        <article class="panel" style="display: flex; flex-direction: column; justify-content: space-between; padding: 14px;">
                            <div>
                                @if ($card->product->primaryImagePath())
                                    <a href="{{ route('products.show', $card->product->slug) }}" style="display: block; margin-bottom: 10px; border-radius: var(--radius-sm); overflow: hidden; background: var(--color-surface-soft); aspect-ratio: 1 / 1;">
                                        <img src="{{ Storage::disk(config('filesystems.media_disk', 'public'))->url($card->product->primaryImagePath()) }}" alt="{{ $card->product->name }}" style="width: 100%; height: 100%; object-fit: cover;">
                                    </a>
                                @endif
                                <a href="{{ route('products.show', $card->product->slug) }}" style="font-weight: 600; display: block; margin-bottom: 4px;">
                                    {{ $card->product->name }}
                                </a>
                                <div class="text-muted" style="font-size: 13px; margin-bottom: 10px;">
                                    {{ $card->product->categoryName }}{{ $card->product->brandName ? ' · ' . $card->product->brandName : '' }}
                                </div>
                            </div>
                            <div>
                                <div class="price" style="margin-bottom: 10px;">
                                    @if ($card->price->found && $card->price->unitPrice)
                                        {{ $card->price->unitPrice->format() }}
                                    @else
                                        <span class="text-muted" style="font-size: 14px;">Liên hệ</span>
                                    @endif
                                </div>
                                @if ($card->defaultVariantUnitId && $card->price->found)
                                    <form method="POST" action="{{ route('cart.items.add') }}">
                                        @csrf
                                        <input type="hidden" name="variant_unit_id" value="{{ $card->defaultVariantUnitId }}">
                                        <input type="hidden" name="quantity" value="1">
                                        <x-storefront.button type="submit" variant="primary" style="width: 100%;">Thêm vào giỏ</x-storefront.button>
                                    </form>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>

                @if ($catalog['last_page'] > 1)
                    <nav aria-label="Phân trang" style="margin-top: 20px; display: flex; gap: 8px; justify-content: center;">
                        @for ($p = 1; $p <= $catalog['last_page']; $p++)
                            <a href="{{ request()->fullUrlWithQuery(['page' => $p]) }}"
                               class="panel"
                               style="padding: 6px 12px; {{ $p === $catalog['page'] ? 'background: var(--color-primary); color: #fff;' : '' }}">
                                {{ $p }}
                            </a>
                        @endfor
                    </nav>
                @endif
            @endif
        </div>
    </div>
</x-layouts.storefront>
