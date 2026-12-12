<x-layouts.storefront title="Trang chủ" description="Cửa hàng tạp hóa trực tuyến - hàng chính hãng, giá tốt mỗi ngày.">
    {{-- Single Top Homepage Slider (image-only, 10s autoslide, internal relative links, no text/CTA overlays) --}}
    @if (count($sliders) > 0)
        @php($mediaDisk = Storage::disk(config('filesystems.media_disk', 'public')))
        <section
            class="hero-slider"
            data-hero-slider
            data-autoslide-ms="10000"
            aria-label="Slider trang chủ"
        >
            <div class="hero-slider__track">
                @foreach ($sliders as $index => $slide)
                    @php($slideHref = $slide->linkUrl ?: '/san-pham')
                    <div
                        class="hero-slider__slide {{ $index === 0 ? 'is-active' : '' }}"
                        data-slide-index="{{ $index }}"
                        aria-hidden="{{ $index === 0 ? 'false' : 'true' }}"
                    >
                        <a href="{{ $slideHref }}" class="hero-slider__link" aria-label="{{ $slide->title }}">
                            @if ($slide->imagePath)
                                <img
                                    src="{{ $mediaDisk->url($slide->imagePath) }}"
                                    alt="{{ $slide->title }}"
                                    class="hero-slider__img"
                                    @if ($index > 0) loading="lazy" decoding="async" @endif
                                >
                            @else
                                <span class="hero-slider__empty" role="img" aria-label="{{ $slide->title }}"></span>
                            @endif
                        </a>
                    </div>
                @endforeach
            </div>

            @if (count($sliders) > 1)
                <button type="button" class="hero-slider__nav hero-slider__nav--prev" data-slider-prev aria-label="Slide trước">
                    <i class="ti ti-chevron-left" aria-hidden="true"></i>
                </button>
                <button type="button" class="hero-slider__nav hero-slider__nav--next" data-slider-next aria-label="Slide tiếp theo">
                    <i class="ti ti-chevron-right" aria-hidden="true"></i>
                </button>
                <div class="hero-slider__dots" role="tablist" aria-label="Chọn slide">
                    @foreach ($sliders as $index => $slide)
                        <button
                            type="button"
                            class="hero-slider__dot {{ $index === 0 ? 'is-active' : '' }}"
                            data-slider-dot="{{ $index }}"
                            aria-label="Chuyển tới slide {{ $index + 1 }}"
                            aria-selected="{{ $index === 0 ? 'true' : 'false' }}"
                        ></button>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    {{-- Service Highlights Strip (4 items, matching reference design File 1) --}}
    <section class="service-strip" aria-label="Cam kết dịch vụ">
        <div class="service-strip__item">
            <span class="service-strip__icon" aria-hidden="true"><i class="ti ti-truck-delivery"></i></span>
            <div>
                <div class="service-strip__title">Giao hàng nhanh</div>
                <div class="service-strip__desc">Giao tận nơi trong ngày</div>
            </div>
        </div>
        <div class="service-strip__item">
            <span class="service-strip__icon" aria-hidden="true"><i class="ti ti-refresh"></i></span>
            <div>
                <div class="service-strip__title">Đổi trả dễ dàng</div>
                <div class="service-strip__desc">Hỗ trợ đổi trả minh bạch</div>
            </div>
        </div>
        <div class="service-strip__item">
            <span class="service-strip__icon" aria-hidden="true"><i class="ti ti-shield-check"></i></span>
            <div>
                <div class="service-strip__title">Thanh toán an toàn</div>
                <div class="service-strip__desc">COD, chuyển khoản, ví điện tử</div>
            </div>
        </div>
        <div class="service-strip__item">
            <span class="service-strip__icon" aria-hidden="true"><i class="ti ti-discount-check"></i></span>
            <div>
                <div class="service-strip__title">Hàng chính hãng</div>
                <div class="service-strip__desc">Kiểm soát hạn sử dụng FEFO</div>
            </div>
        </div>
    </section>

    {{-- Featured Products --}}
    @if (count($featuredProducts) > 0)
        <section class="home-section">
            <div class="section-head">
                <h2 class="section-head__title">Sản phẩm nổi bật</h2>
                <a href="{{ route('products.index', ['sort' => 'featured']) }}" class="section-head__link">
                    Xem tất cả <i class="ti ti-arrow-right" aria-hidden="true"></i>
                </a>
            </div>
            <div class="product-grid product-grid--5">
                @foreach ($featuredProducts as $card)
                    <x-storefront.product-card :card="$card" :discount="$card->discount?->toCardArray()" :is-in-stock="$card->isInStock" :show-stock-badge="true" :show-wishlist="true" :is-wishlisted="in_array($card->product->id, $wishlistedProductIds ?? [], true)" />
                @endforeach
            </div>
        </section>
    @endif

    {{-- Promotional Banner Tiles (HOME_TILE, 3-column row) --}}
    @if (count($tileBanners) > 0)
        <section class="home-section" aria-label="Banner khuyến mãi">
            <div class="banner-tiles">
                @foreach ($tileBanners as $banner)
                    <a href="{{ $banner->linkUrl ?: '/san-pham' }}" class="banner-tile">
                        @if ($banner->imagePath)
                            <img
                                src="{{ Storage::disk(config('filesystems.media_disk', 'public'))->url($banner->imagePath) }}"
                                alt="{{ $banner->title }}"
                                loading="lazy"
                                decoding="async"
                                class="banner-tile__img"
                            >
                        @endif
                        <div class="banner-tile__body">
                            <div class="banner-tile__title">{{ $banner->title }}</div>
                            @if ($banner->subtitle)
                                <div class="banner-tile__sub">{{ $banner->subtitle }}</div>
                            @endif
                            @if ($banner->buttonText)
                                <span class="banner-tile__cta">{{ $banner->buttonText }} <i class="ti ti-arrow-right" aria-hidden="true"></i></span>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Featured Categories --}}
    @if (count($featuredCategories) > 0)
        <section class="home-section">
            <div class="section-head">
                <h2 class="section-head__title">Danh mục nổi bật</h2>
                <a href="{{ route('products.index') }}" class="section-head__link">
                    Xem tất cả <i class="ti ti-arrow-right" aria-hidden="true"></i>
                </a>
            </div>
            <div class="category-strip">
                @foreach ($featuredCategories as $cat)
                    <a href="{{ route('products.index', ['category_id' => $cat->id]) }}" class="category-tile">
                        <span class="category-tile__icon" aria-hidden="true">
                            @if ($cat->imagePath)
                                <img src="{{ Storage::disk(config('filesystems.media_disk', 'public'))->url($cat->imagePath) }}" alt="{{ $cat->name }}" loading="lazy" decoding="async">
                            @else
                                <i class="ti ti-category"></i>
                            @endif
                        </span>
                        <span class="category-tile__name">{{ $cat->name }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Wide Banner (HOME_WIDE) --}}
    @if (count($wideBanners) > 0)
        <section class="home-section" aria-label="Banner nổi bật">
            @foreach ($wideBanners as $banner)
                <a href="{{ $banner->linkUrl ?: '/san-pham' }}" class="banner-wide">
                    @if ($banner->imagePath)
                        <img
                            src="{{ Storage::disk(config('filesystems.media_disk', 'public'))->url($banner->imagePath) }}"
                            alt="{{ $banner->title }}"
                            loading="lazy"
                            decoding="async"
                            class="banner-wide__img"
                        >
                    @endif
                    <div class="banner-wide__content">
                        <div class="banner-wide__title">{{ $banner->title }}</div>
                        @if ($banner->subtitle)
                            <div class="banner-wide__sub">{{ $banner->subtitle }}</div>
                        @endif
                        @if ($banner->buttonText)
                            <span class="btn btn--primary">{{ $banner->buttonText }}</span>
                        @endif
                    </div>
                </a>
            @endforeach
        </section>
    @endif

    {{-- Active Promotions --}}
    @if (count($promotions) > 0)
        <section class="home-section">
            <div class="section-head">
                <h2 class="section-head__title">Khuyến mãi đang diễn ra</h2>
                <a href="{{ route('promotions.index') }}" class="section-head__link">Xem tất cả</a>
            </div>
            <div class="promo-grid">
                @foreach ($promotions as $promo)
                    <div class="promo-card">
                        <div class="promo-card__head">
                            <span class="promo-card__name">{{ $promo->name }}</span>
                            <code class="promo-card__code">{{ $promo->code }}</code>
                        </div>
                        @if ($promo->description)
                            <div class="text-muted promo-card__desc">{{ $promo->description }}</div>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Latest Products --}}
    <section class="home-section">
        <div class="section-head">
            <h2 class="section-head__title">Sản phẩm mới nhất</h2>
            <a href="{{ route('products.index') }}" class="section-head__link">
                Tất cả sản phẩm <i class="ti ti-arrow-right" aria-hidden="true"></i>
            </a>
        </div>
        @if (count($latestProducts) === 0)
            <div class="empty-state">
                <div class="empty-state__icon"><i class="ti ti-package"></i></div>
                <p class="text-muted">Chưa có sản phẩm nào được mở bán.</p>
            </div>
        @else
            <div class="product-grid product-grid--5">
                @foreach ($latestProducts as $card)
                    <x-storefront.product-card :card="$card" :discount="$card->discount?->toCardArray()" :is-in-stock="$card->isInStock" :show-stock-badge="true" :show-wishlist="true" :is-wishlisted="in_array($card->product->id, $wishlistedProductIds ?? [], true)" />
                @endforeach
            </div>
        @endif
    </section>
</x-layouts.storefront>
