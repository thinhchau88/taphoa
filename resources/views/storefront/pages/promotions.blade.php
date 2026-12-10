<x-layouts.storefront title="Khuyến mãi" :breadcrumbs="[['label' => 'Khuyến mãi']]">
    <h1 style="margin-bottom: 18px;">Chương trình khuyến mãi</h1>
    @if (count($promotions) === 0)
        <div class="empty-state panel">
            <p class="text-muted">Hiện chưa có chương trình khuyến mãi nào.</p>
        </div>
    @else
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 16px;">
            @foreach ($promotions as $promo)
                <div class="panel">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                        <h2 style="font-size: 18px; margin: 0;">{{ $promo->name }}</h2>
                        <code>{{ $promo->code }}</code>
                    </div>
                    @if ($promo->description)
                        <p class="text-muted">{{ $promo->description }}</p>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</x-layouts.storefront>
