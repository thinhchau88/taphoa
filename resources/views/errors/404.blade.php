<x-layouts.storefront title="Không tìm thấy trang">
    <div class="empty-state">
        <div class="empty-state__icon"><i class="ti ti-map-search" aria-hidden="true"></i></div>
        <h1>Không tìm thấy trang</h1>
        <p class="text-muted">Trang bạn tìm không tồn tại hoặc đã được chuyển đi.</p>
        <x-storefront.button :href="url('/')">Về trang chủ</x-storefront.button>
    </div>
</x-layouts.storefront>
