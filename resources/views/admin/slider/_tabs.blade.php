<ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link {{ $active === 'sliders' ? 'active' : '' }}" href="{{ route('admin.sliders.index') }}">Slider</a></li>
    <li class="nav-item"><a class="nav-link {{ $active === 'banners' ? 'active' : '' }}" href="{{ route('admin.banners.index') }}">Banner</a></li>
    <li class="nav-item"><a class="nav-link {{ $active === 'featured' ? 'active' : '' }}" href="{{ route('admin.featured.index') }}">Danh mục & sản phẩm nổi bật</a></li>
</ul>
