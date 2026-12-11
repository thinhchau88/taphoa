<x-layouts.storefront title="Trang chủ" description="Cửa hàng tạp hóa trực tuyến - hàng chính hãng, giá tốt mỗi ngày.">
    {{-- Main Slider --}}
    @if (count($sliders) > 0)
        <section class="panel" style="margin-bottom: 28px; background: linear-gradient(135deg, var(--color-primary) 0%, #09696e 100%); color: #fff; padding: 36px 32px; border-radius: var(--radius);">
            <div style="display: grid; gap: 20px;">
                @foreach ($sliders as $index => $slide)
                    <div class="hero-slide" data-slide="{{ $index }}" style="{{ $index === 0 ? '' : 'display: none;' }}">
                        @if ($slide->imagePath)
                            <img src="{{ Storage::disk(config('filesystems.media_disk', 'public'))->url($slide->imagePath) }}" alt="{{ $slide->title }}" style="float: right; max-height: 150px; max-width: 35%; border-radius: var(--radius-sm); margin-left: 16px;">
                        @endif
                        <h1 style="margin: 0 0 8px; font-size: 2rem; color: #fff;">{{ $slide->title }}</h1>
                        @if ($slide->subtitle)
                            <p style="margin: 0 0 18px; max-width: 640px; opacity: .92;">{{ $slide->subtitle }}</p>
                        @endif
                        @if ($slide->linkUrl)
                            <a href="{{ $slide->linkUrl }}" class="btn btn--accent" style="background: var(--color-accent); color: #1f2d0a; font-weight: 600;">
                                {{ $slide->buttonText ?: 'Xem ngay' }}
                            </a>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Promotional banner tiles (admin: Banner, position HOME_TILE) --}}
    @if (count($tileBanners) > 0)
        <section class="home-banner-tiles" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; margin-bottom: 32px;">
            @foreach ($tileBanners as $banner)
                <a href="{{ $banner->linkUrl ?: '#' }}" class="panel" style="display: block; padding: 18px; text-decoration: none; color: inherit; background: var(--color-surface-tint);">
                    @if ($banner->imagePath)
                        <img src="{{ Storage::disk(config('filesystems.media_disk', 'public'))->url($banner->imagePath) }}" alt="{{ $banner->title }}" style="width: 100%; height: 140px; object-fit: cover; border-radius: var(--radius-sm); margin-bottom: 10px;">
                    @endif
                    <div style="font-weight: 700;">{{ $banner->title }}</div>
                    @if ($banner->subtitle)<div class="text-muted" style="font-size: 13px;">{{ $banner->subtitle }}</div>@endif
                    @if ($banner->buttonText)<span style="color: var(--color-primary); font-weight: 600;">{{ $banner->buttonText }} <i class="ti ti-arrow-right"></i></span>@endif
                </a>
            @endforeach
        </section>
    @endif

    {{-- Featured Categories --}}
    @if (count($featuredCategories) > 0)
        <section style="margin-bottom: 32px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
                <h2 style="margin: 0;">Danh mục nổi bật</h2>
                <a href="{{ route('products.index') }}">Xem tất cả <i class="ti ti-arrow-right"></i></a>
            </div>
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 14px;">
                @foreach ($featuredCategories as $cat)
                    <a href="{{ route('products.index', ['category_id' => $cat->id]) }}" class="panel" style="padding: 16px; text-align: center; text-decoration: none; color: inherit;">
                        <div style="font-size: 24px; color: var(--color-primary); margin-bottom: 6px;"><i class="ti ti-category"></i></div>
                        <div style="font-weight: 600;">{{ $cat->name }}</div>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Active Promotions --}}
    @if (count($promotions) > 0)
        <section style="margin-bottom: 32px;">
            <h2 style="margin-bottom: 14px;">Khuyến mãi đang diễn ra</h2>
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 14px;">
                @foreach ($promotions as $promo)
                    <div class="panel" style="background: var(--color-surface-tint); border-color: var(--color-accent);">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                            <span style="font-weight: 700; color: var(--color-primary);">{{ $promo->name }}</span>
                            <code style="background: #fff; padding: 2px 8px; border-radius: 4px; font-weight: 700;">{{ $promo->code }}</code>
                        </div>
                        @if ($promo->description)
                            <div class="text-muted" style="font-size: 13px;">{{ $promo->description }}</div>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Featured Products --}}
    @if (count($featuredProducts) > 0)
        <section style="margin-bottom: 32px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
                <h2 style="margin: 0;">Sản phẩm nổi bật</h2>
                <a href="{{ route('products.index', ['sort' => 'featured']) }}">Xem thêm</a>
            </div>
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 16px;">
                @foreach ($featuredProducts as $card)
                    <article class="panel" style="display: flex; flex-direction: column; justify-content: space-between; padding: 14px;">
                        <div>
                            @if ($card->product->primaryImagePath())
                                <a href="{{ route('products.show', $card->product->slug) }}" style="display: block; margin-bottom: 10px; border-radius: var(--radius-sm); overflow: hidden; background: var(--color-surface-soft); aspect-ratio: 1 / 1;">
                                    <img src="{{ Storage::disk(config('filesystems.media_disk', 'public'))->url($card->product->primaryImagePath()) }}" alt="{{ $card->product->name }}" loading="lazy" decoding="async" style="width: 100%; height: 100%; object-fit: cover;">
                                </a>
                            @endif
                            <a href="{{ route('products.show', $card->product->slug) }}" style="display: block; font-weight: 600; margin-bottom: 6px;">
                                {{ $card->product->name }}
                            </a>
                            <div class="text-muted" style="font-size: 13px; margin-bottom: 10px;">{{ $card->product->categoryName }}</div>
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
                                <form method="POST" action="{{ route('cart.items.add') }}" class="js-add-to-cart">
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
        </section>
    @endif

    {{-- Wide banner (admin: Banner, position HOME_WIDE) --}}
    @foreach ($wideBanners as $banner)
        <section style="margin-bottom: 32px;">
            <a href="{{ $banner->linkUrl ?: '#' }}" class="panel" style="display: block; padding: 24px; text-decoration: none; color: inherit; background: var(--color-surface-tint);">
                @if ($banner->imagePath)
                    <img src="{{ Storage::disk(config('filesystems.media_disk', 'public'))->url($banner->imagePath) }}" alt="{{ $banner->title }}" loading="lazy" decoding="async" style="width: 100%; max-height: 220px; object-fit: cover; border-radius: var(--radius-sm); margin-bottom: 12px;">
                @endif
                <div style="font-size: 1.25rem; font-weight: 700;">{{ $banner->title }}</div>
                @if ($banner->subtitle)<div class="text-muted">{{ $banner->subtitle }}</div>@endif
                @if ($banner->buttonText)<span style="color: var(--color-primary); font-weight: 600;">{{ $banner->buttonText }} <i class="ti ti-arrow-right"></i></span>@endif
            </a>
        </section>
    @endforeach

    {{-- Latest Products --}}
    <section>
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
            <h2 style="margin: 0;">Sản phẩm mới nhất</h2>
            <a href="{{ route('products.index') }}">Tất cả sản phẩm</a>
        </div>
        @if (count($latestProducts) === 0)
            <div class="empty-state">
                <div class="empty-state__icon"><i class="ti ti-package"></i></div>
                <p class="text-muted">Chưa có sản phẩm nào được mở bán.</p>
            </div>
        @else
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 16px;">
                @foreach ($latestProducts as $card)
                    <article class="panel" style="display: flex; flex-direction: column; justify-content: space-between; padding: 14px;">
                        <div>
                            @if ($card->product->primaryImagePath())
                                <a href="{{ route('products.show', $card->product->slug) }}" style="display: block; margin-bottom: 10px; border-radius: var(--radius-sm); overflow: hidden; background: var(--color-surface-soft); aspect-ratio: 1 / 1;">
                                    <img src="{{ Storage::disk(config('filesystems.media_disk', 'public'))->url($card->product->primaryImagePath()) }}" alt="{{ $card->product->name }}" loading="lazy" decoding="async" style="width: 100%; height: 100%; object-fit: cover;">
                                </a>
                            @endif
                            <a href="{{ route('products.show', $card->product->slug) }}" style="display: block; font-weight: 600; margin-bottom: 6px;">
                                {{ $card->product->name }}
                            </a>
                            <div class="text-muted" style="font-size: 13px; margin-bottom: 10px;">{{ $card->product->categoryName }}</div>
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
                                <form method="POST" action="{{ route('cart.items.add') }}" class="js-add-to-cart">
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
        @endif
    </section>
</x-layouts.storefront>
