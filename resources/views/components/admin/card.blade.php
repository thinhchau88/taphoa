{{-- Card with optional title, header actions and footer. --}}
@props(['title' => null])

<div {{ $attributes->class(['card']) }}>
    @if ($title || isset($actions))
        <div class="card-header">
            <h3 class="card-title">{{ $title }}</h3>
            @isset($actions)
                <div class="card-actions">{{ $actions }}</div>
            @endisset
        </div>
    @endif
    @isset($flush)
        {{ $flush }}
    @else
        <div class="card-body">{{ $slot }}</div>
    @endisset
    @isset($footer)
        <div class="card-footer">{{ $footer }}</div>
    @endisset
</div>
