@php
    // $item: SliderData|BannerData|null
    $isBanner = isset($positions);
    $fmt = fn ($d) => $d ? $d->setTimezone(config('shop.display_timezone'))->format('Y-m-d\TH:i') : null;
    $currentImgUrl = $item?->imagePath ? Storage::disk(config('filesystems.media_disk', 'public'))->url($item->imagePath) : null;
@endphp
<div class="row">
    <div class="col-md-6">
        <x-admin.input
            name="title"
            :label="$isBanner ? 'Tiêu đề' : 'Nhãn nội bộ / Alt ảnh'"
            :value="$item?->title"
            :hint="$isBanner ? null : 'Dùng để nhận diện trong trang quản trị và thẻ alt ảnh (không hiển thị chữ đè lên ảnh slider).'"
            required
        />
        @if ($isBanner)
            <x-admin.input name="subtitle" label="Mô tả ngắn" :value="$item?->subtitle" />
        @endif
        <x-admin.input
            name="link_url"
            label="Liên kết đích"
            :value="$item?->linkUrl"
            :hint="$isBanner ? 'Đường dẫn nội bộ (vd: /san-pham) hoặc địa chỉ http(s)://…' : 'Đường dẫn nội bộ bắt đầu bằng / (vd: /san-pham, /khuyen-mai, /san-pham/bia-tiger)'"
        />
        @if ($isBanner)
            <x-admin.input name="button_text" label="Chữ trên nút" :value="$item?->buttonText" />
        @endif
    </div>
    <div class="col-md-6">
        <x-admin.input
            name="image"
            type="file"
            :label="$isBanner ? 'Hình ảnh banner' : 'Hình ảnh slide (khuyến nghị tỷ lệ 16:5)'"
            accept="image/jpeg,image/png,image/webp"
            hint="JPG, PNG hoặc WEBP, tối đa 3 MB. Để trống để giữ ảnh hiện tại."
            data-image-preview-input
        />
        <div class="mb-3">
            <img
                src="{{ $currentImgUrl ?? '' }}"
                alt="Xem trước hình ảnh"
                data-image-preview-target
                style="max-height: 120px; max-width: 100%; border-radius: 6px; border: 1px solid #e5e7eb; {{ $currentImgUrl ? '' : 'display: none;' }}"
            >
        </div>
        <x-admin.input name="sort_order" type="number" label="Thứ tự hiển thị" :value="$item?->sortOrder ?? 0" min="0" />
        <x-admin.input name="starts_at" type="datetime-local" label="Bắt đầu hiển thị (giờ Việt Nam)" :value="$fmt($item?->startsAt)" />
        <x-admin.input name="ends_at" type="datetime-local" label="Kết thúc hiển thị (giờ Việt Nam)" :value="$fmt($item?->endsAt)" />
        <x-admin.checkbox name="is_active" label="Đang bật" :checked="old('is_active', $item?->isActive ?? true)" />
    </div>
</div>
@push('scripts')
<script>
    (function () {
        document.querySelectorAll('[data-image-preview-input]').forEach(function (input) {
            input.addEventListener('change', function (e) {
                const file = e.target.files && e.target.files[0];
                const target = document.querySelector('[data-image-preview-target]');
                if (!file || !target) return;
                const reader = new FileReader();
                reader.onload = function (ev) {
                    target.src = ev.target.result;
                    target.style.display = 'block';
                };
                reader.readAsDataURL(file);
            });
        });
    })();
</script>
@endpush
