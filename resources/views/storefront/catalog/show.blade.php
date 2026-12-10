<x-layouts.storefront :title="$seoTitle" :description="$seoDescription" :canonical="$canonicalUrl" :breadcrumbs="[['label' => 'Sản phẩm', 'url' => route('products.index')], ['label' => $product->name]]">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 28px; margin-bottom: 36px;">
        <div class="panel" style="display: flex; align-items: center; justify-content: center; min-height: 280px; background: var(--color-surface-soft);">
            @if ($product->primaryImagePath())
                <img src="{{ Storage::disk(config('filesystems.media_disk', 'public'))->url($product->primaryImagePath()) }}" alt="{{ $product->name }}" style="max-height: 360px;">
            @else
                <div class="text-muted" style="text-align: center;">
                    <i class="ti ti-photo" style="font-size: 48px;"></i>
                    <div>{{ $product->name }}</div>
                </div>
            @endif
        </div>

        <div class="panel">
            <div class="text-muted" style="font-size: 13px; margin-bottom: 6px;">
                {{ $product->categoryName }}
                @if ($product->brandName)
                    · Thương hiệu: <strong>{{ $product->brandName }}</strong>
                @endif
            </div>
            <h1 style="margin: 0 0 12px; font-size: 1.75rem;">{{ $product->name }}</h1>

            @if ($product->shortDescription)
                <p class="text-muted">{{ $product->shortDescription }}</p>
            @endif

            <h2 style="font-size: 16px; margin: 16px 0 10px;">Chọn phiên bản &amp; đơn vị mua</h2>
            <div style="display: grid; gap: 10px;">
                @foreach ($product->variants as $variant)
                    @foreach ($variant->units as $unit)
                        @if ($unit->isActive && $unit->isSellableOnline)
                            @php
                                $price = $unitPrices[$unit->id] ?? null;
                                $stock = $unitAvailability[$unit->id] ?? 0;
                            @endphp
                            <div style="border: 1px solid var(--color-border); border-radius: var(--radius-sm); padding: 12px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                                <div>
                                    <div style="font-weight: 600;">
                                        {{ $variant->name ? $variant->name . ' — ' : '' }}{{ $unit->unitName }}
                                    </div>
                                    <div class="text-muted" style="font-size: 12px;">
                                        SKU: <code>{{ $variant->sku }}</code> · Tồn kho: <strong>{{ $stock }}</strong>
                                    </div>
                                </div>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <span class="price" style="font-size: 1.25rem;">
                                        @if ($price && $price->found && $price->unitPrice)
                                            {{ $price->unitPrice->format() }}
                                        @else
                                            Liên hệ
                                        @endif
                                    </span>
                                    @if ($price && $price->found && $stock > 0)
                                        <form method="POST" action="{{ route('cart.items.add') }}" style="display: flex; gap: 6px; align-items: center;">
                                            @csrf
                                            <input type="hidden" name="variant_unit_id" value="{{ $unit->id }}">
                                            <input type="number" name="quantity" value="1" min="1" max="{{ $stock }}" style="width: 68px; padding: 6px; border: 1px solid var(--color-border); border-radius: var(--radius-sm);">
                                            <x-storefront.button type="submit" variant="primary">Thêm vào giỏ</x-storefront.button>
                                        </form>
                                    @elseif ($stock <= 0)
                                        <span class="text-muted" style="font-size: 13px;">Hết hàng</span>
                                    @endif
                                </div>
                            </div>
                        @endif
                    @endforeach
                @endforeach
            </div>

            @if ($product->description)
                <div style="margin-top: 20px; padding-top: 16px; border-top: 1px solid var(--color-border);">
                    <h2 style="font-size: 16px;">Mô tả sản phẩm</h2>
                    <div>{!! nl2br(e($product->description)) !!}</div>
                </div>
            @endif
        </div>
    </div>

    @if (count($relatedProducts) > 0)
        <section>
            <h2 style="margin-bottom: 14px;">Sản phẩm liên quan</h2>
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 16px;">
                @foreach ($relatedProducts as $rel)
                    <article class="panel" style="padding: 14px;">
                        <a href="{{ route('products.show', $rel->product->slug) }}" style="font-weight: 600; display: block; margin-bottom: 6px;">{{ $rel->product->name }}</a>
                        <div class="price" style="font-size: 1.15rem;">
                            @if ($rel->price->found && $rel->price->unitPrice)
                                {{ $rel->price->unitPrice->format() }}
                            @else
                                Liên hệ
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif
</x-layouts.storefront>
