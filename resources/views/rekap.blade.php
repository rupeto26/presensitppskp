@extends('layout')
@section('title', 'Rekap Presensi')
@section('page-icon', 'calendar')
@section('page-description', 'Riwayat presensi pegawai per periode')
@section('content')
    @php
        $admin = $riskThreshold !== null;
        $start = \Illuminate\Support\Carbon::parse($filters['start_date']);
        $end = \Illuminate\Support\Carbon::parse($filters['end_date']);
        $periodLabel = $end->locale('id')->translatedFormat('j M Y');
        if (!$start->isSameDay($end)) {
            $periodLabel = $start->locale('id')->translatedFormat($start->year === $end->year ? 'j M' : 'j M Y').' – '.$periodLabel;
        }
        $periodDays = (int) $start->diffInDays($end) + 1;
        $activeFilters = 1 + count(array_filter(array_intersect_key($filters, array_flip(['unit_id', 'employee_type_id', 'user_id', 'risk_only']))));
    @endphp
    <form id="report-form" class="card stack report-filters" action="{{ route('rekap.index') }}" method="get" data-today="{{ $today }}">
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
            <div class="field-row period-field">
                <span id="period-label" hidden>Periode</span>
                <button type="button" class="period-trigger" aria-haspopup="dialog" aria-controls="period-panel" aria-expanded="false" aria-labelledby="period-label period-value period-days" hidden>
                    @include('partials.icon', ['icon' => 'calendar'])
                    <span id="period-value">{{ $periodLabel }}</span>
                    <span id="period-days">{{ $periodDays }} hari</span>
                    <span class="period-chevron">@include('partials.icon', ['icon' => 'chevron'])</span>
                </button>
                <div class="period-fallback">
                    <label>Tanggal awal <input name="start_date" type="date" value="{{ $filters['start_date'] }}" required></label>
                    <label>Tanggal akhir <input name="end_date" type="date" value="{{ $filters['end_date'] }}" required></label>
                </div>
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

    @include('partials.period-picker')

    <section @class(['card report-results', 'report-results-admin' => $admin]) aria-labelledby="report-results-title">
        <header class="report-results-header">
            <div>
                <h2 id="report-results-title">{{ $employee?->name ?? 'Daftar presensi' }}</h2>
                @unless ($admin)
                    @php
                        $nik = filled($employee->nik) ? $employee->maskedNik() : null;
                        $unitName = $employee->unit?->name;
                    @endphp
                    @if ($nik !== null || filled($unitName))
                        <p>@if ($nik !== null)<span class="nik">NIK {{ $nik }}</span>@endif
                            @if ($nik !== null && filled($unitName)) · @endif
                            @if (filled($unitName)){{ $unitName }}@endif</p>
                    @endif
                @endunless
            </div>
            <p>{{ $rows->total() - $absentCount }} presensi{{ $absentCount > 0 ? " · {$absentCount} tidak hadir" : '' }}</p>
        </header>

        <div class="report-desktop">
            <table class="report-table" role="table" aria-label="Rekap Presensi">
                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col" role="columnheader" class="report-date-column">Tanggal</th>
                        @if ($admin)
                            <th scope="col" role="columnheader" class="report-employee-column">Pegawai</th>
                        @endif
                        <th scope="col" role="columnheader">Masuk</th>
                        <th scope="col" role="columnheader">Keluar</th>
                        <th scope="col" role="columnheader" class="report-duration-column">Jam kerja</th>
                        <th scope="col" role="columnheader" class="report-status-column">Status</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @forelse ($rows as $attendance)
                        @php($date = $attendance->date->toDateString())
                        <tr role="row" data-mobile-card>
                            <th scope="row" role="rowheader" @class(['report-date', 'report-sunday' => $attendance->date->isSunday()])>
                                <time datetime="{{ $date }}">
                                    <span>{{ $attendance->date->day }}</span>
                                    <span>
                                        <span class="report-month">{{ $attendance->date->locale('id')->translatedFormat('M Y') }}</span>
                                        <span>{{ $attendance->date->locale('id')->translatedFormat('l') }}</span>
                                    </span>
                                </time>
                            </th>
                            @if ($admin)
                                <td role="cell" class="report-employee">
                                    <strong>{{ $attendance->user->name }}</strong>
                                    @if (filled($attendance->user->nik))
                                        <p class="nik">{{ $attendance->user->nik }}</p>
                                    @endif
                                    @if (filled($attendance->user->unit?->name))
                                        <p class="report-unit" title="{{ $attendance->user->unit->name }}">{{ $attendance->user->unit->name }}</p>
                                    @endif
                                </td>
                            @endif
                            @foreach (['in' => 'Masuk', 'out' => 'Keluar'] as $side => $sideLabel)
                                <td role="cell" class="report-side">
                                    @include('partials.attendance-side')
                                </td>
                            @endforeach
                            <td role="cell" class="report-duration">
                                <span class="report-mobile-label" aria-hidden="true">Jam kerja</span>
                                <span class="work-time">{{ $attendance->reportWorkDuration() }}</span>
                            </td>
                            <td role="cell" class="report-status">
                                @include('partials.attendance-notes')
                            </td>
                        </tr>
                    @empty
                        <tr role="row" class="report-empty">
                            <td role="cell" colspan="{{ $admin ? 6 : 5 }}">
                                @include('partials.icon', ['icon' => 'calendar'])
                                <p>Belum ada presensi pada {{ $periodLabel }}. Pilih periode lain atau longgarkan filter.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('partials.pagination', ['pages' => $rows, 'label' => 'Halaman rekap'])
    </section>
@endsection
