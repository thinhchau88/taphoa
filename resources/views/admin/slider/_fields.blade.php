@php
    // $item: SliderData|BannerData|null
    $fmt = fn ($d) => $d ? $d->setTimezone(config('shop.display_timezone'))->format('Y-m-d\TH:i') : null;
@endphp
<div class="row">
    <div class="col-md-6">
        <x-admin.input name="title" label="Tiêu đề" :value="$item?->title" required />
        <x-admin.input name="subtitle" label="Mô tả ngắn" :value="$item?->subtitle" />
        <x-admin.input name="link_url" label="Liên kết đích" :value="$item?->linkUrl" hint="Đường dẫn nội bộ (vd: /san-pham) hoặc địa chỉ http(s)://…" />
        <x-admin.input name="button_text" label="Chữ trên nút" :value="$item?->buttonText" />
    </div>
    <div class="col-md-6">
        <x-admin.input name="image" type="file" label="Hình ảnh" accept="image/jpeg,image/png,image/webp" hint="JPG, PNG hoặc WEBP, tối đa 3 MB. Để trống để giữ ảnh hiện tại." />
        @if ($item?->imagePath)
            <img src="{{ Storage::disk(config('filesystems.media_disk', 'public'))->url($item->imagePath) }}" alt="" style="max-height: 90px; border-radius: 6px;" class="mb-3">
        @endif
        <x-admin.input name="sort_order" type="number" label="Thứ tự hiển thị" :value="$item?->sortOrder ?? 0" min="0" />
        <x-admin.input name="starts_at" type="datetime-local" label="Bắt đầu hiển thị (giờ Việt Nam)" :value="$fmt($item?->startsAt)" />
        <x-admin.input name="ends_at" type="datetime-local" label="Kết thúc hiển thị (giờ Việt Nam)" :value="$fmt($item?->endsAt)" />
        <x-admin.checkbox name="is_active" label="Đang bật" :checked="old('is_active', $item?->isActive ?? true)" />
    </div>
</div>
