{{--
    Bootstrap modal. Open it with data-bs-toggle="modal" data-bs-target="#<id>".
    <x-admin.modal id="confirm-delete" title="Xóa?"> ... <x-slot:footer> ... </x-slot:footer> </x-admin.modal>
--}}
@props(['id', 'title' => null, 'size' => null])

<div class="modal modal-blur fade" id="{{ $id }}" tabindex="-1" role="dialog" aria-hidden="true" @if ($title) aria-labelledby="{{ $id }}-title" @endif>
    <div class="modal-dialog modal-dialog-centered {{ $size ? 'modal-'.$size : '' }}" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="{{ $id }}-title">{{ $title }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">{{ $slot }}</div>
            @isset($footer)
                <div class="modal-footer">{{ $footer }}</div>
            @endisset
        </div>
    </div>
</div>
