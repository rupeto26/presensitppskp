<div class="avatar" aria-hidden="true">
    @if ($person->reference_photo_path)
        <img src="{{ route('reference.photo', $person) }}" alt="" width="64" height="64">
    @else
        <span>{{ collect(preg_split('/\s+/u', trim($person->name), 3))->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('') }}</span>
    @endif
</div>
