@extends('layout')
@section('title', 'Rekap Presensi')
@section('page-icon', 'calendar')
@section('page-description', 'Riwayat presensi pegawai per periode')
@section('content')
    @php
        $admin = $riskThreshold !== null;
        $formatDate = fn ($date) => \Illuminate\Support\Carbon::parse($date)->locale('id')->translatedFormat('d M Y');
        $activeFilters = 1 + count(array_filter(array_intersect_key($filters, array_flip(['unit_id', 'employee_type_id', 'user_id', 'risk_only']))));
    @endphp
    <form class="card stack report-filters" action="{{ route('rekap.index') }}" method="get">
        <button type="button" class="filter-toggle" data-filter-toggle aria-controls="report-filter-fields" aria-expanded="false" hidden>
            <span>Filter (<span data-filter-count>{{ $activeFilters }}</span> aktif)</span>
            @include('partials.icon', ['icon' => 'chevron'])
        </button>
        <div id="report-filter-fields" class="stack">
            @if ($admin)
                @foreach (['unit_id' => ['Unit Kerja', $units], 'employee_type_id' => ['Tipe Pegawai', $types], 'user_id' => ['Pegawai', $employees]] as $field => [$label, $options])
                    <label class="field-row">{{ $label }}
                        <select name="{{ $field }}">
                            <option value="">Semua</option>
                            @foreach ($options as $option)
                                <option value="{{ $option->id }}" @selected(($filters[$field] ?? null) == $option->id)>{{ $option->name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
            @endif
            <div class="field-row">
                <span id="period-label">Periode</span>
                <details class="date-range" data-date-range>
                    <summary aria-labelledby="period-label period-value">
                        <span class="calendar-icon">@include('partials.icon', ['icon' => 'calendar'])</span>
                        <span id="period-value">{{ $formatDate($filters['start_date']) }} - {{ $formatDate($filters['end_date']) }}</span>
                    </summary>
                    <div class="date-fields">
                        <label>Tanggal awal <input name="start_date" type="date" value="{{ $filters['start_date'] }}" required></label>
                        <label>Tanggal akhir <input name="end_date" type="date" value="{{ $filters['end_date'] }}" required></label>
                    </div>
                </details>
            </div>
            @if ($admin)
                <label class="check"><input name="risk_only" type="checkbox" value="1" @checked(!empty($filters['risk_only']))> Hanya yang perlu dicek</label>
            @endif
        </div>
        <div class="actions">
            <button type="submit" class="primary" data-loading-text="Mencari...">@include('partials.icon', ['icon' => 'search']) Cari</button>
            <button type="submit" class="secondary" data-loading-text="Mengunduh..." data-download formaction="{{ route('rekap.download') }}">@include('partials.icon', ['icon' => 'excel']) Unduh</button>
            @if ($admin)
                <button type="submit" class="secondary" data-loading-text="Mengunduh..." data-download formaction="{{ route('rekap.downloadDetailed') }}">@include('partials.icon', ['icon' => 'excel']) Unduh Lengkap</button>
            @endif
        </div>
    </form>

    <div class="card stack report-results">
        <div class="table-scroll report-desktop" tabindex="0" role="region" aria-label="Tabel rekap yang dapat digulir">
            <table class="report-table">
                <colgroup>
                    <col class="report-number">
                    <col class="report-nik">
                    <col class="report-name" span="2">
                    <col class="report-period">
                </colgroup>
                @foreach (['Masuk', 'Keluar'] as $sideLabel)
                    <colgroup>
                        <col class="report-hour">
                        <col class="report-office">
                        <col class="report-distance">
                        <col class="report-ip">
                        <col class="report-note">
                    </colgroup>
                @endforeach
                <colgroup>
                    <col class="report-duration">
                    <col class="report-description">
                </colgroup>
                <thead>
                    <tr>
                        @foreach (['#', 'NIK', 'Nama Pegawai', 'Nama Unit Kerja', 'Periode'] as $label)
                            <th scope="col" rowspan="2">{{ $label }}</th>
                        @endforeach
                        <th scope="colgroup" colspan="5">Masuk</th>
                        <th scope="colgroup" colspan="5">Keluar</th>
                        <th scope="col" rowspan="2">Jam Kerja</th>
                        <th scope="col" rowspan="2">Keterangan</th>
                    </tr>
                    <tr>
                        @foreach (['Masuk', 'Keluar'] as $sideLabel)
                            @foreach (['Waktu', 'Lokasi', 'Jarak', 'IP', 'Catatan'] as $label)
                                <th scope="col">{{ $label }}</th>
                            @endforeach
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $attendance)
                        @php($notes = last($report->row($attendance, riskThreshold: $riskThreshold)))
                        <tr>
                            <td>{{ $rows->firstItem() + $loop->index }}</td>
                            <td class="nik">{{ ($admin ? $attendance->user->nik : $attendance->user->maskedNik()) ?? '-' }}</td>
                            <th scope="row">{{ $attendance->user->name }}</th>
                            <td>{{ $attendance->user->unit?->name ?? '-' }}</td>
                            <td><time datetime="{{ $attendance->date->toDateString() }}">{{ $attendance->date->toDateString() }}</time></td>
                            @foreach (['in', 'out'] as $side)
                                @include('partials.attendance-side')
                            @endforeach
                            <td class="work-time">{{ $attendance->workDuration() }}</td>
                            <td>
                                @include('partials.attendance-notes')
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="17" class="table-empty">Tidak ada presensi pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="report-cards" data-mobile-cards>
            @forelse ($rows as $attendance)
                @php($notes = last($report->row($attendance, riskThreshold: $riskThreshold)))
                <article class="card report-card" data-mobile-card>
                    <header>
                        <h2>{{ $attendance->user->name }}</h2>
                        <p class="nik">NIK {{ ($admin ? $attendance->user->nik : $attendance->user->maskedNik()) ?? '-' }}</p>
                    </header>
                    <dl class="card-values">
                        <div><dt>Unit kerja</dt><dd>{{ $attendance->user->unit?->name ?? '-' }}</dd></div>
                        <div><dt>Periode</dt><dd><time datetime="{{ $attendance->date->toDateString() }}">{{ $formatDate($attendance->date) }}</time></dd></div>
                        <div><dt>Jam kerja</dt><dd class="work-time">{{ $attendance->workDuration() }}</dd></div>
                    </dl>
                    <div class="report-card-sides">
                        @foreach (['in' => 'Masuk', 'out' => 'Keluar'] as $side => $label)
                            <section>
                                <h3>{{ $label }}</h3>
                                <dl class="card-values">@include('partials.attendance-side', ['asCard' => true])</dl>
                            </section>
                        @endforeach
                    </div>
                    <section class="report-card-notes">
                        <h3>Keterangan</h3>
                        @include('partials.attendance-notes')
                        @if (!$notes && (!$admin || (!$attendance->in_photo_path && !$attendance->out_photo_path && !$attendance->photos_pruned_at)))
                            <p>-</p>
                        @endif
                    </section>
                </article>
            @empty
                <p>Tidak ada presensi pada periode ini.</p>
            @endforelse
        </div>
        @include('partials.pagination', ['pages' => $rows, 'label' => 'Halaman rekap', 'showSingle' => true])
    </div>
@endsection
