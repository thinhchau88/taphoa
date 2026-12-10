{{--
    Modal dialog. Open it with any element carrying data-modal-open="<id>".
    <x-storefront.modal id="login-modal" title="Đăng nhập"> ... <x-slot:footer> ... </x-slot:footer> </x-storefront.modal>
--}}
@props(['id', 'title' => null, 'size' => null])

<div class="modal" id="{{ $id }}" role="dialog" aria-modal="true" aria-hidden="true" @if ($title) aria-labelledby="{{ $id }}-title" @endif>
    <div class="modal__backdrop"></div>
    <div {{ $attributes->class(['modal__dialog', 'modal__dialog--lg' => $size === 'lg']) }}>
        <div class="modal__header">
            <h2 class="modal__title" id="{{ $id }}-title">{{ $title }}</h2>
            <button type="button" class="modal__close" data-modal-close aria-label="Đóng"><i class="ti ti-x" aria-hidden="true"></i></button>
        </div>
        <div class="modal__body">{{ $slot }}</div>
        @isset($footer)
            <div class="modal__footer">{{ $footer }}</div>
        @endisset
    </div>
</div>
