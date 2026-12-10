{{-- Page title row with breadcrumbs and action buttons (default slot). --}}
@props(['title' => null, 'pretitle' => null, 'breadcrumbs' => []])

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                @if ($breadcrumbs)
                    <ol class="breadcrumb mb-1" aria-label="Đường dẫn">
                        <li class="breadcrumb-item"><a href="{{ Route::has('admin.dashboard') ? route('admin.dashboard') : '#' }}">Quản trị</a></li>
                        @foreach ($breadcrumbs as $item)
                            <li class="breadcrumb-item {{ $loop->last ? 'active' : '' }}" @if ($loop->last) aria-current="page" @endif>
                                @if (! $loop->last && ! empty($item['url']))
                                    <a href="{{ $item['url'] }}">{{ $item['label'] }}</a>
                                @else
                                    {{ $item['label'] }}
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @endif
                @if ($pretitle)
                    <div class="page-pretitle">{{ $pretitle }}</div>
                @endif
                @if ($title)
                    <h2 class="page-title">{{ $title }}</h2>
                @endif
            </div>
            @if (trim($slot) !== '')
                <div class="col-auto ms-auto d-print-none">
                    <div class="btn-list">{{ $slot }}</div>
                </div>
            @endif
        </div>
    </div>
</div>
