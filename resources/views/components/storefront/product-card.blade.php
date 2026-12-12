{{--
    Reusable storefront product card matching images/ reference design.
    Optional props ($discount, $isInStock, $showStockBadge, $isWishlisted, $showWishlist)
    are wired incrementally in Batches 2, 4, and 5 without faking data in Batch 1.
--}}
@props([
    'card',
    'discount' => null,
    'isInStock' => null,
    'showStockBadge' => false,
    'isWishlisted' => false,
    'showWishlist' => false,
    'showQuickAdd' => true,
])

@php
    $product = $card->product;
    $imagePath = $product->primaryImagePath();
    $imageUrl = $imagePath
        ? Storage::disk(config('filesystems.media_disk', 'public'))->url($imagePath)
        : null;
    $hasPrice = $card->price->found && $card->price->unitPrice !== null;
    $canQuickAdd = $showQuickAdd
        && $card->defaultVariantUnitId !== null
        && $hasPrice
        && ($isInStock === null || $isInStock === true);
@endphp

<article class="product-card">
    <div class="product-card__media">
        @if ($discount !== null && ! empty($discount['label']))
            <span class="badge badge--sale product-card__discount">{{ $discount['label'] }}</span>
        @endif

        @if ($showWishlist && Route::has('wishlist.toggle'))
            <button
                type="button"
                class="product-card__wishlist {{ $isWishlisted ? 'is-active' : '' }}"
                data-wishlist-toggle="{{ $product->id }}"
                data-wishlist-url="{{ route('wishlist.toggle', $product->id) }}"
                aria-label="{{ $isWishlisted ? 'Bỏ yêu thích' : 'Thêm vào yêu thích' }}"
                aria-pressed="{{ $isWishlisted ? 'true' : 'false' }}"
            >
                <i class="ti {{ $isWishlisted ? 'ti-heart-filled' : 'ti-heart' }}" aria-hidden="true"></i>
            </button>
        @endif

        <a href="{{ route('products.show', $product->slug) }}" class="product-card__thumb">
            @if ($imageUrl)
                <img
                    src="{{ $imageUrl }}"
                    alt="{{ $product->name }}"
                    loading="lazy"
                    decoding="async"
                    class="product-card__img"
                >
            @else
                <span class="product-card__placeholder" aria-hidden="true">
                    <i class="ti ti-photo"></i>
                </span>
            @endif
        </a>

        @if ($canQuickAdd)
            <form method="POST" action="{{ route('cart.items.add') }}" class="product-card__quick-add js-add-to-cart">
                @csrf
                <input type="hidden" name="variant_unit_id" value="{{ $card->defaultVariantUnitId }}">
                <input type="hidden" name="quantity" value="1">
                <button type="submit" class="product-card__add-btn" title="Thêm vào giỏ" aria-label="Thêm {{ $product->name }} vào giỏ">
                    <i class="ti ti-plus" aria-hidden="true"></i>
                </button>
            </form>
        @endif
    </div>

    <div class="product-card__body">
        <div class="product-card__meta">
            {{ $product->categoryName }}@if ($product->brandName) · {{ $product->brandName }}@endif
        </div>

        <h3 class="product-card__title">
            <a href="{{ route('products.show', $product->slug) }}">{{ $product->name }}</a>
        </h3>

        <div class="product-card__price-row">
            @if ($discount !== null && ! empty($discount['final_price_formatted']))
                <span class="price product-card__price">{{ $discount['final_price_formatted'] }}</span>
                <span class="price price--old">{{ $discount['original_price_formatted'] ?? '' }}</span>
            @elseif ($hasPrice)
                <span class="price product-card__price">{{ $card->price->unitPrice->format() }}</span>
            @else
                <span class="text-muted product-card__contact">Liên hệ</span>
            @endif
        </div>

        @if ($discount !== null && ! empty($discount['ends_at_iso']))
            <div class="product-card__countdown" data-countdown-end="{{ $discount['ends_at_iso'] }}"></div>
        @endif

        @if ($showStockBadge && $isInStock !== null)
            <div class="product-card__stock">
                @if ($isInStock)
                    <span class="badge badge--success">Còn hàng</span>
                @else
                    <span class="badge badge--danger-soft">Hết hàng</span>
                @endif
            </div>
        @endif
    </div>
</article>
