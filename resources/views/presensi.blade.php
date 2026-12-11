@extends('layout')
@section('title', 'Presensi Daring')
@section('page-icon', 'face-scan')
@section('page-description', 'Lakukan presensi dengan wajah dan lokasi Anda')
@section('content')
    <section class="card attendance-flow"
        @if ($hasReference) id="attendance" data-endpoint="{{ route('presensi.store') }}" data-max-gps-accuracy="{{ $maxGpsAccuracy }}" @endif>
        <div class="attendance-grid">
            @if ($hasReference)
                <div class="attendance-camera">
                    <div class="camera-instruction">
                        <h2 data-camera-status aria-live="polite" aria-atomic="true">Memuat model wajah...</h2>
                        <span class="step-chip" data-step-chip hidden></span>
                    </div>
                    <div class="camera-stage" data-camera-stage>
                        <div class="camera-preview">
                            <video autoplay muted playsinline width="640" height="480" aria-label="Pratinjau kamera"></video>
                            <svg class="face-guide" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true" hidden>
                                <path d="M2 20V2h18m60 0h18v18m0 60v18H80m-60 0H2V80" vector-effect="non-scaling-stroke"/>
                            </svg>
                            <svg data-turn-arrow width="56" height="44" viewBox="0 0 40 32" aria-hidden="true" hidden>
                                <path d="M35 16H6m0 0 11-11M6 16l11 11" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </div>
                        <div class="turn-meter" data-turn-meter hidden>
                            <div class="turn-track" data-turn-progress role="progressbar" aria-label="Progres toleh" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span></span></div>
                            <span data-turn-done role="img" aria-label="Tahap toleh selesai" hidden>@include('partials.icon', ['icon' => 'check'])</span>
                        </div>
                    </div>
                    <div class="notice error camera-error">
                        @include('partials.icon', ['icon' => 'info'])
                        <p data-error role="alert" tabindex="-1" hidden></p>
                    </div>
                    <div data-result tabindex="-1" hidden>
                        <svg class="success-mark" width="56" height="56" viewBox="0 0 56 56" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="28" cy="28" r="24" pathLength="100"/>
                            <path d="m16 28 8 8 16-16" pathLength="100"/>
                        </svg>
                        <div class="result-copy">
                            <h2 data-result-title></h2>
                            <p class="result-time" data-result-time></p>
                            <p data-result-date></p>
                            <p data-result-place></p>
                        </div>
                    </div>
                    <button type="button" class="primary" data-retry hidden>Ulangi</button>
                    <noscript><p class="notice error">Aktifkan JavaScript untuk memakai kamera dan mengambil presensi.</p></noscript>
                </div>
                <div class="attendance-location">
                    <h2 class="card-title">@include('partials.icon', ['icon' => 'map-pin']) Informasi Lokasi</h2>
                    <p data-gps aria-live="polite" aria-atomic="true">Mengambil lokasi</p>
                    <div class="gps-progress" data-gps-progress aria-hidden="true">
                        <span></span><span></span><span></span>
                    </div>
                    <p class="location-empty">
                        @include('partials.icon', ['icon' => 'map-pin'])
                        Lokasi belum tersedia.
                    </p>
                    <div data-location hidden>
                        <div class="distance-box" data-distance-box>
                            @include('partials.icon', ['icon' => 'building'])
                            <p data-distance-label>-</p>
                        </div>
                        <div class="map" data-map role="region" aria-label="Peta posisi dan radius kantor"></div>
                        <p data-map-status role="status"></p>
                    </div>
                </div>
            @endif
            <div class="attendance-reference">
                <h2 class="card-title">@include('partials.icon', ['icon' => 'camera']) Foto Referensi</h2>
                @if ($hasReference)
                    <div class="reference-photo">
                        <img src="{{ route('reference.photo', $user) }}" width="368" height="532" fetchpriority="high" alt="Foto referensi {{ $user->name }}">
                    </div>
                @else
                    <p class="reference-empty">Wajah referensi belum didaftarkan. Hubungi admin.</p>
                @endif
            </div>
        </div>
        @if ($hasReference)
            <dl class="attendance-summary">
                @foreach ([
                    ['target', 'Akurasi Lokasi', 'accuracy'],
                    ['building', 'Lokasi Presensi', 'office'],
                    ['map-pin', 'Jarak', 'distance'],
                    ['network', 'Jaringan', 'network'],
                ] as [$summaryIcon, $label, $field])
                    <div class="summary-item">
                        <dt>
                            <span class="summary-icon" aria-hidden="true">@include('partials.icon', ['icon' => $summaryIcon])</span>
                            {{ $label }}
                        </dt>
                        <dd data-summary-{{ $field }}>-</dd>
                    </div>
                @endforeach
            </dl>
            <dialog data-conflict aria-label="Konfirmasi presensi ulang" aria-describedby="conflict-message">
                <span class="dialog-info" aria-hidden="true">@include('partials.icon', ['icon' => 'info'])</span>
                <div id="conflict-message" class="conflict-message">
                    <p data-conflict-message></p>
                    <p data-existing-location></p>
                    <p>Apakah Anda mau melakukan presensi kembali?</p>
                    <p data-pending></p>
                    <p data-pending-location></p>
                    <p data-pending-ip></p>
                </div>
                <form method="dialog" class="actions">
                    <button class="secondary" value="cancel" autofocus>Batal</button>
                    <button class="primary" value="confirm" data-loading-text="Menyimpan...">Simpan Presensi</button>
                </form>
            </dialog>
            <script type="application/json" data-offices>@json($offices)</script>
            <script type="application/json" data-wfh-locations>@json($wfhLocations)</script>
        @endif
    </section>
@endsection
