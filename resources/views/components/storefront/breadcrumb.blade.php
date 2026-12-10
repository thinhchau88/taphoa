{{-- Breadcrumb trail. :items="[['label' => 'Giỏ hàng', 'url' => route('cart.index')], ['label' => 'Thanh toán']]" — "Trang chủ" is added automatically; the last item is the current page. --}}
@props(['items' => []])

<nav class="breadcrumb" aria-label="Đường dẫn">
    <a href="{{ url('/') }}">Trang chủ</a>
    @foreach ($items as $item)
        <span class="breadcrumb__sep" aria-hidden="true">/</span>
        @if (! $loop->last && ! empty($item['url']))
            <a href="{{ $item['url'] }}">{{ $item['label'] }}</a>
        @else
            <span class="{{ $loop->last ? 'breadcrumb__current' : '' }}" @if ($loop->last) aria-current="page" @endif>{{ $item['label'] }}</span>
        @endif
    @endforeach
</nav>
