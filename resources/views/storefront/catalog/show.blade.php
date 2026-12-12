<x-layouts.storefront :title="$seoTitle" :description="$seoDescription" :canonical="$canonicalUrl" :breadcrumbs="[['label' => 'Sản phẩm', 'url' => route('products.index')], ['label' => $product->name]]">
    @php
        $sellableUnits = [];
        $attributeGroups = [];
        foreach ($product->variants as $variant) {
            foreach ($variant->attributes as $attrName => $attrValue) {
                $attributeGroups[$attrName] ??= [];
                if (! in_array($attrValue, $attributeGroups[$attrName], true)) {
                    $attributeGroups[$attrName][] = $attrValue;
                }
            }

            if ($variant->status !== \App\Modules\Product\Enums\VariantStatus::ACTIVE) {
                continue;
            }
            foreach ($variant->units as $unit) {
                if (! $unit->isActive || ! $unit->isSellableOnline) {
                    continue;
                }
                $price = $unitPrices[$unit->id] ?? null;
                $unitDiscount = ($unitDiscounts ?? [])[$unit->id] ?? null;
                $stock = $unitAvailability[$unit->id] ?? 0;
                $sellableUnits[] = [
                    'variant' => $variant,
                    'unit' => $unit,
                    'price' => $price,
                    'discount' => $unitDiscount,
                    'stock' => $stock,
                    'inStock' => $stock > 0,
                    'label' => ($variant->name ? $variant->name.' — ' : '').$unit->unitName,
                ];
            }
        }

        $mediaDisk = Storage::disk(config('filesystems.media_disk', 'public'));
        $galleryImages = [];
        foreach ($product->images as $img) {
            $galleryImages[] = [
                'id' => $img->id,
                'url' => $mediaDisk->url($img->path),
                'alt' => $img->altText ?: $product->name,
                'isPrimary' => $img->isPrimary,
            ];
        }
        $mainImage = $galleryImages[0] ?? null;
    @endphp

    <div class="product-detail">
        {{-- Left Column: Multi-Image Gallery (Phase E, File 5) --}}
        <div class="product-gallery" data-product-gallery>
            <div class="product-gallery__stage">
                @if ($mainImage !== null)
                    <img
                        src="{{ $mainImage['url'] }}"
                        alt="{{ $mainImage['alt'] }}"
                        class="product-gallery__main-img"
                        data-gallery-main
                    >
                @else
                    <div class="product-detail__placeholder text-muted">
                        <i class="ti ti-photo" aria-hidden="true"></i>
                        <div>{{ $product->name }}</div>
                    </div>
                @endif
            </div>

            @if (count($galleryImages) > 1)
                <div class="product-gallery__thumbs" role="list" aria-label="Ảnh sản phẩm">
                    @foreach ($galleryImages as $idx => $img)
                        <button
                            type="button"
                            class="product-gallery__thumb {{ $idx === 0 ? 'is-active' : '' }}"
                            data-gallery-thumb
                            data-src="{{ $img['url'] }}"
                            data-alt="{{ $img['alt'] }}"
                            aria-label="Xem ảnh {{ $idx + 1 }} của {{ $product->name }}"
                            aria-current="{{ $idx === 0 ? 'true' : 'false' }}"
                        >
                            <img src="{{ $img['url'] }}" alt="{{ $img['alt'] }}" loading="lazy" decoding="async">
                        </button>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Right Column: Product Info, Unit Selector, Tinted Specs & 4 Service Tiles (File 5) --}}
        <div class="product-detail__info">
            <div class="product-detail__meta">
                <span>{{ $product->categoryName }}</span>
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
                        $unitDiscount = $entry['discount'];
                        $stock = $entry['stock'];
                        $inStock = $entry['inStock'];
                        $hasPrice = $price && $price->found && $price->unitPrice;
                    @endphp
                    <div class="unit-option {{ ! $inStock ? 'is-out-of-stock' : '' }}" data-unit-option="{{ $unit->id }}">
                        <div class="unit-option__head">
                            <div>
                                <div class="unit-option__name">
                                    {{ $entry['label'] }}
                                    @if ($unitDiscount !== null)
                                        <span class="badge badge--sale">{{ $unitDiscount->label }}</span>
                                    @endif
                                </div>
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
                            <div class="unit-option__price-group">
                                @if ($unitDiscount !== null)
                                    <span class="price unit-option__price">{{ $unitDiscount->finalUnitPrice->format() }}</span>
                                    <span class="price price--old">{{ $unitDiscount->originalUnitPrice->format() }}</span>
                                    @if ($unitDiscount->endsAtIso !== null)
                                        <div class="unit-option__countdown" data-countdown-end="{{ $unitDiscount->endsAtIso }}"></div>
                                    @endif
                                @elseif ($hasPrice)
                                    <span class="price unit-option__price">{{ $price->unitPrice->format() }}</span>
                                @else
                                    <span class="price unit-option__price">Liên hệ</span>
                                @endif
                            </div>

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

            @if (Route::has('wishlist.toggle'))
                @php($detailWishlisted = in_array($product->id, $wishlistedProductIds ?? [], true))
                <div class="product-detail__actions">
                    <button
                        type="button"
                        class="product-detail__wishlist-btn {{ $detailWishlisted ? 'is-active' : '' }}"
                        data-wishlist-toggle="{{ $product->id }}"
                        data-wishlist-url="{{ route('wishlist.toggle', $product->id) }}"
                        aria-pressed="{{ $detailWishlisted ? 'true' : 'false' }}"
                    >
                        <i class="ti {{ $detailWishlisted ? 'ti-heart-filled' : 'ti-heart' }}" aria-hidden="true"></i>
                        <span data-wishlist-label>{{ $detailWishlisted ? 'Đã lưu yêu thích' : 'Thêm vào yêu thích' }}</span>
                    </button>
                </div>
            @endif

            {{-- Tinted Attributes & Specifications Panel (File 5) --}}
            <div class="product-specs-panel">
                <div class="product-specs-panel__title">Thông tin sản phẩm</div>
                <dl class="product-specs-list">
                    <div class="product-specs-list__row">
                        <dt>Danh mục</dt>
                        <dd>{{ $product->categoryName }}</dd>
                    </div>
                    @if ($product->brandName)
                        <div class="product-specs-list__row">
                            <dt>Thương hiệu</dt>
                            <dd>{{ $product->brandName }}</dd>
                        </div>
                    @endif
                    @foreach ($attributeGroups as $attrName => $values)
                        <div class="product-specs-list__row">
                            <dt>{{ $attrName }}</dt>
                            <dd>{{ implode(', ', $values) }}</dd>
                        </div>
                    @endforeach
                    <div class="product-specs-list__row">
                        <dt>Quản lý hạn dùng</dt>
                        <dd>{{ $product->trackExpiry ? 'Kiểm soát FEFO theo lô hàng' : 'Tiêu chuẩn cửa hàng' }}</dd>
                    </div>
                    <div class="product-specs-list__row">
                        <dt>Chính sách đổi trả</dt>
                        <dd>{{ $product->isReturnable ? 'Hỗ trợ đổi trả theo quy định' : 'Không áp dụng đổi trả' }}</dd>
                    </div>
                </dl>
            </div>

            {{-- 4 Service Tiles (File 5) --}}
            <div class="product-service-grid" aria-label="Cam kết sản phẩm">
                <div class="product-service-tile">
                    <i class="ti ti-discount-check" aria-hidden="true"></i>
                    <span>100% Chính hãng</span>
                </div>
                <div class="product-service-tile">
                    <i class="ti ti-calendar-check" aria-hidden="true"></i>
                    <span>Chuẩn hạn FEFO</span>
                </div>
                <div class="product-service-tile">
                    <i class="ti ti-shield-check" aria-hidden="true"></i>
                    <span>Thanh toán an toàn</span>
                </div>
                <div class="product-service-tile">
                    <i class="ti ti-truck-delivery" aria-hidden="true"></i>
                    <span>Giao nhanh trong ngày</span>
                </div>
            </div>
        </div>
    </div>

    {{-- Description & Detail Tabs (File 5) --}}
    <section class="product-tabs" data-product-tabs>
        <div class="product-tabs__nav" role="tablist" aria-label="Chi tiết sản phẩm">
            <button
                type="button"
                class="product-tabs__btn is-active"
                role="tab"
                id="tab-btn-description"
                aria-selected="true"
                aria-controls="tab-panel-description"
                data-product-tab="description"
            >Mô tả sản phẩm</button>
            <button
                type="button"
                class="product-tabs__btn"
                role="tab"
                id="tab-btn-specs"
                aria-selected="false"
                aria-controls="tab-panel-specs"
                data-product-tab="specs"
            >Thông số chi tiết</button>
        </div>

        <div class="product-tabs__panel is-active" id="tab-panel-description" role="tabpanel" aria-labelledby="tab-btn-description" data-product-tab-panel="description">
            @if ($product->description)
                <div class="product-tabs__prose">{!! nl2br(e($product->description)) !!}</div>
            @elseif ($product->shortDescription)
                <div class="product-tabs__prose">{{ $product->shortDescription }}</div>
            @else
                <p class="text-muted">Thông tin mô tả chi tiết cho sản phẩm này đang được cập nhật.</p>
            @endif
        </div>

        <div class="product-tabs__panel" id="tab-panel-specs" role="tabpanel" aria-labelledby="tab-btn-specs" data-product-tab-panel="specs" hidden>
            <div class="table-wrap">
                <table class="table">
                    <tbody>
                        <tr>
                            <th style="width: 220px;">Tên sản phẩm</th>
                            <td>{{ $product->name }}</td>
                        </tr>
                        <tr>
                            <th>Danh mục</th>
                            <td>{{ $product->categoryName }}</td>
                        </tr>
                        @if ($product->brandName)
                            <tr>
                                <th>Thương hiệu</th>
                                <td>{{ $product->brandName }}</td>
                            </tr>
                        @endif
                        @foreach ($attributeGroups as $attrName => $values)
                            <tr>
                                <th>{{ $attrName }}</th>
                                <td>{{ implode(', ', $values) }}</td>
                            </tr>
                        @endforeach
                        <tr>
                            <th>Đơn vị bán trực tuyến</th>
                            <td>
                                @if ($sellableUnits !== [])
                                    {{ implode(', ', array_map(static fn (array $e): string => $e['label'], $sellableUnits)) }}
                                @else
                                    Chưa mở bán trực tuyến
                                @endif
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    {{-- Phase H: Directional Related Products Horizontal Slider (hidden when 0 active related products) --}}
    @if (count($relatedProducts) > 0)
        <section class="home-section related-slider" data-related-slider aria-label="Sản phẩm liên quan">
            <div class="section-head">
                <h2 class="section-head__title">Sản phẩm liên quan</h2>
                <div class="related-slider__controls">
                    <button type="button" class="related-slider__arrow" data-related-prev aria-label="Xem sản phẩm liên quan trước">
                        <i class="ti ti-chevron-left" aria-hidden="true"></i>
                    </button>
                    <button type="button" class="related-slider__arrow" data-related-next aria-label="Xem sản phẩm liên quan tiếp theo">
                        <i class="ti ti-chevron-right" aria-hidden="true"></i>
                    </button>
                </div>
            </div>

            <div class="related-slider__track" data-related-track>
                @foreach ($relatedProducts as $rel)
                    <div class="related-slider__item">
                        <x-storefront.product-card :card="$rel" :discount="$rel->discount?->toCardArray()" :is-in-stock="$rel->isInStock" :show-stock-badge="true" :show-wishlist="true" :is-wishlisted="in_array($rel->product->id, $wishlistedProductIds ?? [], true)" />
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</x-layouts.storefront>
