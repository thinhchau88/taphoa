@php
    $mediaDisk = config('filesystems.media_disk', 'public');
    $bannerUrl = $category->bannerPath ? Storage::disk($mediaDisk)->url($category->bannerPath) : null;
    $categoryUrl = route('categories.show', $category->slug);
@endphp
<x-layouts.storefront :title="$seoTitle" :description="$seoDescription" :canonical="$canonicalUrl" :breadcrumbs="$breadcrumbs">
    {{-- Category Header / Banner --}}
    <section class="category-hero {{ $bannerUrl ? 'category-hero--has-banner' : 'category-hero--plain' }}">
        @if ($bannerUrl)
            <div class="category-hero__banner">
                <img
                    src="{{ $bannerUrl }}"
                    alt="{{ $category->name }}"
                    class="category-hero__img"
                    decoding="async"
                >
            </div>
        @endif
        <div class="category-hero__body">
            <div class="category-hero__head">
                <h1 class="category-hero__title">{{ $category->name }}</h1>
                <span class="badge badge--muted">{{ $catalog['total'] }} sản phẩm</span>
            </div>
            @if ($category->description)
                <p class="category-hero__desc">{{ $category->description }}</p>
            @endif
            @if (count($childCategories) > 0)
                <nav class="category-subnav" aria-label="Danh mục con">
                    @foreach ($childCategories as $child)
                        <a href="{{ route('categories.show', $child->slug) }}" class="category-subnav__pill">
                            @if ($child->imagePath)
                                <img
                                    src="{{ Storage::disk($mediaDisk)->url($child->imagePath) }}"
                                    alt="{{ $child->name }}"
                                    class="category-subnav__thumb"
                                    loading="lazy"
                                    decoding="async"
                                >
                            @endif
                            <span>{{ $child->name }}</span>
                        </a>
                    @endforeach
                </nav>
            @endif
        </div>
    </section>

    <div class="layout-split layout-split--aside">
        {{-- Sidebar Filters --}}
        <aside class="panel">
            <h2 style="font-size: 18px; margin-bottom: 14px;">Bộ lọc sản phẩm</h2>
            <form method="GET" action="{{ $categoryUrl }}" style="display: grid; gap: 12px;">
                <div>
                    <label for="f-q" style="font-weight: 600; font-size: 13px;">Từ khóa</label>
                    <input id="f-q" type="text" name="q" value="{{ $filters['q'] }}" placeholder="Tìm trong {{ $category->name }}..." class="form-control" style="width: 100%; padding: 8px; border: 1px solid var(--color-border); border-radius: var(--radius-sm);">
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

                <div class="form-cols form-cols--2" style="gap: 8px;">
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
                <a href="{{ $categoryUrl }}" class="text-muted" style="text-align: center; font-size: 13px;">Xóa bộ lọc</a>
            </form>
        </aside>

        {{-- Product Grid --}}
        <div>
            @if (count($catalog['items']) === 0)
                <div class="empty-state">
                    <div class="empty-state__icon"><i class="ti ti-package-off"></i></div>
                    <p class="text-muted">Chưa có sản phẩm phù hợp trong danh mục này.</p>
                    <a href="{{ route('products.index') }}" class="btn btn--outline" style="margin-top: 12px;">Xem tất cả sản phẩm</a>
                </div>
            @else
                <div class="product-grid product-grid--4">
                    @foreach ($catalog['items'] as $card)
                        <x-storefront.product-card :card="$card" :discount="$card->discount?->toCardArray()" :is-in-stock="$card->isInStock" :show-stock-badge="true" :show-wishlist="true" :is-wishlisted="in_array($card->product->id, $wishlistedProductIds ?? [], true)" />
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
