@php
    // $item: SliderData|BannerData, $now: CarbonImmutable (UTC)
    if (! $item->isActive) { [$cls, $txt] = ['bg-secondary-lt', 'Đang tắt']; }
    elseif ($item->startsAt && $item->startsAt->gt($now)) { [$cls, $txt] = ['bg-blue-lt', 'Chờ hiển thị']; }
    elseif ($item->endsAt && $item->endsAt->lt($now)) { [$cls, $txt] = ['bg-red-lt', 'Đã hết hạn']; }
    else { [$cls, $txt] = ['bg-green-lt', 'Đang hiển thị']; }
@endphp
<span class="badge {{ $cls }}">{{ $txt }}</span>
