@extends('layout')
@section('title', 'Presensi Daring')
@section('main-class', 'attendance-page')
@section('page-icon', 'face-scan')
@section('page-description', 'Lakukan presensi dengan wajah dan lokasi Anda')
@section('content')
    <section class="card attendance-flow"
        @if ($hasReference) id="attendance" data-endpoint="{{ route('presensi.store') }}" data-max-gps-accuracy="{{ $maxGpsAccuracy }}" data-max-gps-accuracy-office="{{ $maxGpsAccuracyOffice }}" @endif>
        <div class="attendance-grid">
            @if ($hasReference)
                <div class="attendance-camera">
                    <div class="camera-instruction">
                        <h2 data-camera-status aria-live="polite" aria-atomic="true"></h2>
                        <span class="step-chip" data-step-chip hidden></span>
                    </div>
                    <div class="camera-stage" data-camera-stage>
                        <div class="camera-preview">
                            <div class="camera-image">
                                <video autoplay muted playsinline width="640" height="480" aria-label="Pratinjau kamera" hidden></video>
                                <svg class="face-guide" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true" hidden>
                                    <path d="M2 20V2h18m60 0h18v18m0 60v18H80m-60 0H2V80" vector-effect="non-scaling-stroke"/>
                                </svg>
                                <svg data-turn-arrow width="56" height="44" viewBox="0 0 40 32" aria-hidden="true" hidden>
                                    <path d="M35 16H6m0 0 11-11M6 16l11 11" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </div>
                            <img class="reference-photo" src="{{ route('reference.photo', $user) }}" width="120" height="160" alt="Foto referensi">
                            <p class="camera-wait" data-location-wait role="status">Memeriksa lokasi</p>
                            <div class="location-block" data-location-block hidden>
                                <span class="location-block-pin" aria-hidden="true">@include('partials.icon', ['icon' => 'map-pin'])</span>
                                <span class="location-block-network" aria-hidden="true">@include('partials.icon', ['icon' => 'network'])</span>
                                <p data-block-message role="alert"></p>
                                <button class="primary" type="button" data-block-retry></button>
                            </div>
                            <div class="location-block" data-camera-error hidden>
                                <span aria-hidden="true">@include('partials.icon', ['icon' => 'info'])</span>
                                <p data-error role="alert" tabindex="-1"></p>
                                <button type="button" class="primary" data-retry>Ulangi</button>
                            </div>
                        </div>
                        <div class="turn-meter" data-turn-meter hidden>
                            <div class="turn-track" data-turn-progress role="progressbar" aria-label="Progres toleh" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span></span></div>
                            <span data-turn-done role="img" aria-label="Tahap toleh selesai" hidden>@include('partials.icon', ['icon' => 'check'])</span>
                        </div>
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
                    <noscript><p class="notice error">Aktifkan JavaScript untuk memakai kamera dan mengambil presensi.</p></noscript>
                </div>
                <div class="attendance-location">
                    <h2 class="card-title">@include('partials.icon', ['icon' => 'map-pin']) Lokasi</h2>
                    <div class="gps-progress" data-gps-progress aria-hidden="true">
                        <span></span><span></span><span></span>
                    </div>
                    <p class="distance-box location-empty">
                        @include('partials.icon', ['icon' => 'map-pin'])
                        Lokasi belum tersedia
                    </p>
                    <div data-location hidden>
                        <div class="distance-box" data-distance-box>
                            @include('partials.icon', ['icon' => 'building'])
                            <p data-distance-label></p>
                        </div>
                        <div class="attendance-map">
                            <div class="map" data-map role="region" aria-label="Peta posisi dan radius presensi"></div>
                            <p data-map-status role="status"></p>
                        </div>
                        <dl class="location-details">
                            <div><dt>Jaringan</dt><dd data-network></dd></div>
                            <div><dt>Akurasi</dt><dd data-accuracy></dd></div>
                        </dl>
                    </div>
                </div>
            @else
                <div class="reference-empty">
                    <h2>Foto referensi</h2>
                    <p>Wajah referensi belum didaftarkan. Hubungi admin.</p>
                </div>
            @endif
        </div>
        @if ($hasReference)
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
