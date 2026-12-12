<x-layouts.storefront title="Sản phẩm yêu thích" :breadcrumbs="[['label' => 'Sản phẩm yêu thích']]">
    @php($mediaDisk = Storage::disk(config('filesystems.media_disk', 'public')))
    <div class="section-head">
        <h1 class="page-title" style="margin: 0;">Sản phẩm yêu thích ({{ count($entries) }})</h1>
        <a href="{{ route('products.index') }}" class="section-head__link">
            Tiếp tục mua sắm <i class="ti ti-arrow-right" aria-hidden="true"></i>
        </a>
    </div>

    @if (count($entries) === 0)
        <div class="empty-state panel">
            <div class="empty-state__icon"><i class="ti ti-heart-off"></i></div>
            <h2>Chưa có sản phẩm yêu thích</h2>
            <p class="text-muted">Nhấn vào biểu tượng trái tim trên sản phẩm để lưu lại và xem nhanh bất cứ lúc nào.</p>
            <x-storefront.button :href="route('products.index')" variant="primary">Khám phá sản phẩm</x-storefront.button>
        </div>
    @else
        <div class="product-grid product-grid--4 wishlist-grid">
            @foreach ($entries as $entry)
                <div class="wishlist-grid__cell" data-wishlist-item="{{ $entry->productId }}">
                    @if ($entry->state === \App\Modules\Sales\DTOs\WishlistEntryData::STATE_ACTIVE && $entry->card !== null)
                        <x-storefront.product-card
                            :card="$entry->card"
                            :discount="$entry->card->discount?->toCardArray()"
                            :is-in-stock="$entry->card->isInStock"
                            :show-stock-badge="true"
                            :show-wishlist="true"
                            :is-wishlisted="true"
                        />
                        @if ($entry->unavailableLabel === 'Không bán online')
                            <div class="wishlist-grid__note">
                                <span class="badge badge--muted">Không bán online</span>
                            </div>
                        @endif
                    @else
                        <article class="product-card product-card--unavailable">
                            <div class="product-card__media">
                                <div class="product-card__thumb">
                                    @if ($entry->primaryImagePath)
                                        <img
                                            src="{{ $mediaDisk->url($entry->primaryImagePath) }}"
                                            alt="{{ $entry->name }}"
                                            loading="lazy"
                                            decoding="async"
                                            class="product-card__img"
                                        >
                                    @else
                                        <span class="product-card__placeholder" aria-hidden="true">
                                            <i class="ti ti-package-off"></i>
                                        </span>
                                    @endif
                                </div>
                            </div>
                            <div class="product-card__body">
                                <h3 class="product-card__title">{{ $entry->name }}</h3>
                                <div class="product-card__stock">
                                    <span class="badge badge--danger-soft">{{ $entry->unavailableLabel ?? 'Không khả dụng' }}</span>
                                </div>
                                <button type="button" class="btn btn--secondary btn--sm btn--block" style="margin-top: 10px;" disabled>Không thể thêm vào giỏ</button>
                            </div>
                        </article>
                    @endif

                    <form method="POST" action="{{ route('wishlist.remove', $entry->productId) }}" class="wishlist-grid__remove-form">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn--outline btn--sm btn--block">
                            <i class="ti ti-trash" aria-hidden="true"></i> Xóa khỏi yêu thích
                        </button>
                    </form>
                </div>
            @endforeach
        </div>
    @endif
</x-layouts.storefront>
