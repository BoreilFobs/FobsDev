{{-- A window over the page for a form that would otherwise take room (Bootstrap modal). Opened by a button with
     data-bs-toggle="modal" data-bs-target="#id"; $open reopens it when its form came back with errors.
     The slot is the <form> with .modal-body and .modal-footer inside. It is printed at the end of the page,
     outside the layout's columns, so nothing can cover it. --}}
@props(['id', 'title', 'open' => false])
@push('modals')
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-title" aria-hidden="true" @if($open) data-open @endif>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="{{ $id }}-title">{{ $title }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            {{ $slot }}
        </div>
    </div>
</div>
@endpush
