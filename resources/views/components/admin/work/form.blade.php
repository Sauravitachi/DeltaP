@props(['id', 'title', 'store', 'update' => null, 'submit' => 'Save'])

{{-- One form for adding and editing. Buttons with data-form open it, and data-values fills it in (see work.js). --}}
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST" action="{{ $store }}" data-store="{{ $store }}" data-update="{{ $update }}"
            data-title="{{ $title }}" @if ($errors->any() && old('_form') === $id) data-reopen="{{ json_encode(old()) }}" @endif>
            @csrf
            <input type="hidden" name="_form" value="{{ $id }}">
            <input type="hidden" name="_id">
            <input type="hidden" name="_method" value="POST">
            <div class="modal-header">
                <h2 class="modal-title" id="{{ $id }}-title">{{ $title }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                @if ($errors->any() && old('_form') === $id)
                    @include('admin.hr._errors')
                @endif
                {{ $slot }}
            </div>
            <div class="modal-footer">
                <button type="button" class="btn me-auto" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary">{{ $submit }}</button>
            </div>
        </form>
    </div>
</div>
