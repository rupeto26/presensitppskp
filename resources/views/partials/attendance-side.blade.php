@php
    $at = $attendance->{$side.'_at'};
    $office = $attendance->{$side.'Office'};
    $mode = $attendance->{$side.'_mode'};
    $distance = $attendance->{$side.'_distance_m'};
    $values = [
        'Waktu' => $at?->format('H:i:s') ?? '-',
        'Lokasi' => $office?->name ?? $mode ?? '-',
        'Jarak' => $distance === null ? '-' : $distance.' m',
        'IP' => !$at ? '-' : ($attendance->{$side.'_ip_is_office'} ? 'Kantor' : 'Luar'),
        'Catatan' => $attendance->{$side.'_note'},
    ];
@endphp
@foreach ($values as $label => $value)
    @if ($asCard ?? false)
        <div><dt>{{ $label }}</dt><dd>
            @if ($label === 'Waktu' && $at)
                <time datetime="{{ $at->toIso8601String() }}">{{ $value }}</time>
            @else
                {{ blank($value) ? '-' : $value }}
            @endif
        </dd></div>
    @elseif ($label === 'Waktu' && $at)
        <td class="work-time"><time datetime="{{ $at->toIso8601String() }}">{{ $value }}</time></td>
    @else
        <td>{{ $value }}</td>
    @endif
@endforeach
