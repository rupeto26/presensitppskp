<span class="report-mobile-label" aria-hidden="true">{{ $sideLabel }}</span>
@php
    $at = $attendance->{$side.'_at'};
@endphp
@if (!$attendance->exists)
    <p>Tidak hadir</p>
@elseif ($at)
    @php
        $mode = $attendance->{$side.'_mode'};
        $location = match ($mode) {
            'WFO' => $attendance->{$side.'Office'}?->name,
            'WFH' => $attendance->{$side.'WfhLocation'}?->name,
            default => null,
        };
        $distance = $attendance->{$side.'_distance_m'};
        $distanceLabel = match (true) {
            $distance === null => null,
            $distance < 1000 => $distance."\u{00A0}m",
            default => number_format($distance / 1000, 1, ',', '.')."\u{00A0}km",
        };
        if ($mode === 'WFH' && $distanceLabel !== null) {
            $distanceLabel .= ' dari kantor';
        }
        $note = $attendance->locationNote($side);
        if (blank($note) && $mode === 'WFO' && $attendance->{$side.'_ip_is_office'} === false) {
            $note = 'IP luar';
        }
    @endphp
    <div class="report-side-time">
        <time datetime="{{ $at->toIso8601String() }}" title="{{ $at->format('H:i:s') }}">{{ $at->format('H.i') }}</time>
        @if ($mode)
            <span @class([$mode === 'WFH' ? 'admin-badge badge-upcoming' : 'report-plain'])>{{ $mode }}</span>
        @endif
    </div>
    @if ($location)
        <p>{{ $location }}</p>
    @endif
    @if ($distanceLabel)
        <p>{{ $distanceLabel }}</p>
    @endif
    @if (filled($note))
        <p>{{ $note }}</p>
    @endif
@elseif ($side === 'out')
    <p>{{ $date === $today ? 'Belum presensi' : 'Tidak presensi' }}</p>
@elseif ($attendance->out_at)
    <p>Tidak presensi</p>
@else
    <p>-</p>
@endif
