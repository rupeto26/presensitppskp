@props(['id', 'formKey', 'heading', 'action', 'submit', 'patch' => false, 'face' => false])

<dialog class="drawer" id="{{ $id }}" aria-labelledby="{{ $id }}-title" @if (old('_form') === $formKey) data-drawer-autoopen @endif>
    <form action="{{ $action }}" method="post" @if ($face) enctype="multipart/form-data" data-face-form data-face-row="{{ $face }}" @endif>
        @csrf
        @if ($patch)
            @method('PATCH')
        @endif
        <input type="hidden" name="_form" value="{{ $formKey }}">
        <header class="drawer-header">
            <h2 id="{{ $id }}-title">{{ $heading }}</h2>
            <button class="admin-icon" type="button" aria-label="Tutup" data-drawer-close>@include('partials.icon', ['icon' => 'x'])</button>
        </header>
        <div class="drawer-body stack">{{ $slot }}</div>
        <footer class="drawer-footer">
            <button class="secondary" type="button" data-drawer-close>Batal</button>
            <button class="primary" type="submit" data-loading-text="Menyimpan...">{{ $submit }}</button>
        </footer>
    </form>
</dialog>
