@if ($notes)<p>{{ $notes }}</p>@endif
@if ($admin)
    @foreach (['in' => 'masuk', 'out' => 'keluar'] as $photoSide => $label)
        @if ($attendance->{$photoSide.'_photo_path'})
            <a data-snapshot href="{{ route('presensi.snapshot', [$attendance, $photoSide]) }}">Lihat foto {{ $label }}</a>
        @endif
    @endforeach
    @if ($attendance->photos_pruned_at)
        <p>Foto dihapus (retensi)</p>
    @endif
@endif
