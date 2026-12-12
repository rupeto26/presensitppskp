@php
    $late = $attendance->late_minutes;
    $early = $attendance->early_leave_minutes;
@endphp
<div class="admin-badges">
    @if ($late > 0)
        <span class="admin-badge badge-warn">Terlambat {{ $attendance::reportMinutes($late) }}</span>
    @endif
    @if ($early > 0)
        <span class="admin-badge badge-warn">Pulang cepat {{ $attendance::reportMinutes($early) }}</span>
    @endif
    @if (!$attendance->exists)
        <span class="admin-badge badge-missing">Tidak hadir</span>
    @elseif (!$attendance->in_at && $attendance->out_at)
        <span class="admin-badge badge-missing">Tidak presensi masuk</span>
    @elseif ($attendance->in_at && !$attendance->out_at && $date <= $today)
        @if ($date === $today)
            <span class="report-plain">Masih bekerja</span>
        @else
            <span class="admin-badge badge-missing">Tidak presensi keluar</span>
        @endif
    @elseif ($attendance->in_at && $attendance->out_at && !$late && !$early)
        <span class="report-plain">Tepat waktu</span>
    @endif
    @if ($admin)
        @foreach (['in' => 'masuk', 'out' => 'keluar'] as $riskSide => $riskLabel)
            @php($score = $attendance->{$riskSide.'_risk_score'})
            @if ($score !== null && $score >= $riskThreshold)
                <span class="admin-badge badge-missing report-risk-badge">Perlu dicek · skor {{ $score }} ({{ $riskLabel }})</span>
            @endif
        @endforeach
    @endif
</div>
@if ($admin && ($attendance->in_photo_path || $attendance->out_photo_path || $attendance->photos_pruned_at))
    <div class="report-photos">
        @foreach (['in' => 'masuk', 'out' => 'keluar'] as $photoSide => $photoLabel)
            @if ($attendance->{$photoSide.'_photo_path'})
                <a data-snapshot href="{{ route('presensi.snapshot', [$attendance, $photoSide]) }}">Foto {{ $photoLabel }}</a>
            @endif
        @endforeach
        @if ($attendance->photos_pruned_at)
            <p>Foto dihapus (retensi)</p>
        @endif
    </div>
@endif
