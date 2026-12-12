<x-layouts.storefront :title="$seoTitle" :description="$seoDescription" :canonical="$canonicalUrl" :breadcrumbs="[['label' => 'Sản phẩm', 'url' => route('products.index')], ['label' => $product->name]]">
    @php
        $sellableUnits = [];
        foreach ($product->variants as $variant) {
            if ($variant->status !== \App\Modules\Product\Enums\VariantStatus::ACTIVE) {
                continue;
            }
            foreach ($variant->units as $unit) {
                if (! $unit->isActive || ! $unit->isSellableOnline) {
                    continue;
                }
                $price = $unitPrices[$unit->id] ?? null;
                $stock = $unitAvailability[$unit->id] ?? 0;
                $sellableUnits[] = [
                    'variant' => $variant,
                    'unit' => $unit,
                    'price' => $price,
                    'stock' => $stock,
                    'inStock' => $stock > 0,
                    'label' => ($variant->name ? $variant->name.' — ' : '').$unit->unitName,
                ];
            }
        }
        $primaryImage = $product->primaryImagePath();
        $mediaDisk = Storage::disk(config('filesystems.media_disk', 'public'));
    @endphp

    <div class="product-detail">
        <div class="product-detail__gallery card">
            @if ($primaryImage)
                <img src="{{ $mediaDisk->url($primaryImage) }}" alt="{{ $product->name }}" class="product-detail__main-img">
            @else
                <div class="product-detail__placeholder text-muted">
                    <i class="ti ti-photo" aria-hidden="true"></i>
                    <div>{{ $product->name }}</div>
                </div>
            @endif
        </div>

        <div class="product-detail__info card">
            <div class="product-detail__meta">
                {{ $product->categoryName }}
                @if ($product->brandName)
                    · Thương hiệu: <strong>{{ $product->brandName }}</strong>
                @endif
            </div>
            <h1 class="product-detail__title">{{ $product->name }}</h1>

            @if ($product->shortDescription)
                <p class="text-muted product-detail__short-desc">{{ $product->shortDescription }}</p>
            @endif

            <h2 class="product-detail__subhead">Chọn phiên bản &amp; đơn vị mua</h2>
            <div class="unit-selector-list">
                @forelse ($sellableUnits as $entry)
                    @php
                        $variant = $entry['variant'];
                        $unit = $entry['unit'];
                        $price = $entry['price'];
                        $stock = $entry['stock'];
                        $inStock = $entry['inStock'];
                        $hasPrice = $price && $price->found && $price->unitPrice;
                    @endphp
                    <div class="unit-option {{ ! $inStock ? 'is-out-of-stock' : '' }}" data-unit-option="{{ $unit->id }}">
                        <div class="unit-option__head">
                            <div>
                                <div class="unit-option__name">{{ $entry['label'] }}</div>
                                <div class="unit-option__sku">SKU: <code>{{ $unit->sku ?: $variant->sku }}</code></div>
                            </div>
                            <div class="unit-option__status">
                                @if ($inStock)
                                    <span class="badge badge--success">Còn hàng</span>
                                @else
                                    <span class="badge badge--danger-soft">Hết hàng</span>
                                @endif
                            </div>
                        </div>

                        <div class="unit-option__buy">
                            <span class="price unit-option__price">
                                @if ($hasPrice)
                                    {{ $price->unitPrice->format() }}
                                @else
                                    Liên hệ
                                @endif
                            </span>

                            @if ($hasPrice && $inStock)
                                <form method="POST" action="{{ route('cart.items.add') }}" class="unit-option__form js-add-to-cart">
                                    @csrf
                                    <input type="hidden" name="variant_unit_id" value="{{ $unit->id }}">
                                    <div class="qty-stepper" data-qty-stepper>
                                        <button type="button" class="qty-stepper__btn" data-qty-dec aria-label="Giảm số lượng">−</button>
                                        <input
                                            type="number"
                                            name="quantity"
                                            value="1"
                                            min="1"
                                            max="{{ $stock }}"
                                            class="qty-stepper__input"
                                            aria-label="Số lượng {{ $entry['label'] }}"
                                        >
                                        <button type="button" class="qty-stepper__btn" data-qty-inc aria-label="Tăng số lượng">+</button>
                                    </div>
                                    <x-storefront.button type="submit" variant="primary" size="sm">Thêm vào giỏ</x-storefront.button>
                                </form>
                            @elseif (! $inStock)
                                <button type="button" class="btn btn--secondary btn--sm" disabled>Tạm hết hàng</button>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="text-muted">Sản phẩm hiện chưa có đơn vị mở bán trực tuyến.</p>
                @endforelse
            </div>

            @if ($product->description)
                <div class="product-detail__desc">
                    <h2 class="product-detail__subhead">Mô tả sản phẩm</h2>
                    <div>{!! nl2br(e($product->description)) !!}</div>
                </div>
            @endif
        </div>
    </div>

    @if (count($relatedProducts) > 0)
        <section class="home-section">
            <div class="section-head">
                <h2 class="section-head__title">Sản phẩm liên quan</h2>
            </div>
            <div class="product-grid product-grid--4">
                @foreach ($relatedProducts as $rel)
                    <x-storefront.product-card :card="$rel" :is-in-stock="$rel->isInStock" :show-stock-badge="true" />
                @endforeach
            </div>
        </section>
    @endif
</x-layouts.storefront>
