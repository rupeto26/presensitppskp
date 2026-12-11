@extends('layout')
@section('title', 'Beranda')
@section('page-icon', 'clock')
@section('page-description', 'Ringkasan presensi hari ini')
@section('content')
    @php
        $person = auth()->user()->loadMissing(['unit', 'employeeType']);
    @endphp
    <div class="card identity">
        @include('partials.avatar')
        <div>
            <h2>{{ $person->name }}</h2>
            <p>{{ $person->unit?->name ?? 'Unit belum ditetapkan' }}</p>
            @if ($person->employeeType)<p>{{ $person->employeeType->name }}</p>@endif
        </div>
    </div>
    <section class="card today" aria-labelledby="today-title">
        <h2 class="card-title" id="today-title">@include('partials.icon', ['icon' => 'clock']) Hari ini</h2>
        <p class="quiet">{{ $today->translatedFormat('l, j F Y') }}</p>
        <dl class="time-summary">
            @foreach (['Masuk' => $attendance?->in_at, 'Keluar' => $attendance?->out_at] as $label => $time)
                <div class="summary-item">
                    <dt>
                        <span class="summary-icon">@include('partials.icon', ['icon' => 'clock'])</span>
                        {{ $label }}
                    </dt>
                    <dd>{{ $time?->format('H:i') ?? '--:--' }}</dd>
                    @unless ($time)<dd class="time-status">Belum presensi</dd>@endunless
                </div>
            @endforeach
            <div class="summary-item">
                <dt>
                    <span class="summary-icon">@include('partials.icon', ['icon' => 'clock'])</span>
                    Jam kerja
                </dt>
                <dd>{{ $attendance?->workDuration() ?? '00:00:00' }}</dd>
            </div>
        </dl>
        @if ($attendance?->late_minutes > 0)<p class="status-warning">Terlambat {{ $attendance->late_minutes }} menit</p>@endif
        @if ($attendance?->early_leave_minutes > 0)<p class="status-warning">Pulang cepat {{ $attendance->early_leave_minutes }} menit</p>@endif
    </section>
    @if ($person->role === 'pegawai')
        <a class="button primary full" href="{{ route('presensi.show') }}">@include('partials.icon', ['icon' => 'camera']) Ambil Presensi {{ $sideLabel }}</a>
    @endif
@endsection
