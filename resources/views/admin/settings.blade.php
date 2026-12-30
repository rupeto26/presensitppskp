@extends('layout')
@section('title', 'Pengaturan presensi')
@section('page-icon', 'shield')
@section('page-description', 'Atur ketentuan presensi')
@section('content')
    @php
        $fields = [
            'jam_masuk' => ['Jam masuk', 'Presensi masuk setelah jam ini dihitung terlambat.'],
            'jam_pulang' => ['Jam pulang', 'Presensi keluar sebelum jam ini dihitung pulang cepat.'],
            'jam_batas_masuk_keluar' => ['Batas masuk dan keluar', 'Mulai jam ini, sistem mencatat presensi sebagai presensi keluar.'],
            'face_threshold' => ['Ambang kecocokan wajah', 'Sistem hanya menerima jarak wajah yang sama dengan atau di bawah nilai ini.'],
            'max_gps_accuracy_m' => ['Batas akurasi GPS (m)', 'Berlaku di luar Wi-Fi kantor, termasuk WFH. Sampel terbaik ditolak jika simpangannya melebihi batas ini.'],
            'max_gps_accuracy_office_m' => ['Batas akurasi di Wi-Fi kantor (m)', 'Berlaku di dalam radius kantor dengan IP kantor, misalnya untuk PC tanpa GPS. Jika lebih kecil dari batas akurasi GPS, batas akurasi GPS yang dipakai.'],
            'wfh_allowed' => ['Izinkan presensi di lokasi WFH', 'Jika tidak diizinkan, presensi hanya sah di kantor.'],
            'risk_flag_threshold' => ['Ambang tandai risiko', 'Skor yang mencapai ambang ini ditandai untuk diperiksa di rekap.'],
            'risk_reject_threshold' => ['Ambang tolak risiko', 'Gunakan 0 untuk menonaktifkan penolakan atau nilai minimal sebesar ambang penandaan.'],
            'photo_retention_months' => ['Simpan foto presensi (bulan)', 'Foto presensi lebih lama dari batas ini dihapus otomatis tiap tanggal 1. Unduh rekap dulu jika perlu arsip.'],
        ];
        $ranges = [
            'face_threshold' => ['0.30', '0.70', 'any'],
            'max_gps_accuracy_m' => [10, 1000, 1],
            'max_gps_accuracy_office_m' => [10, 1000, 1],
            'risk_flag_threshold' => [0, 100, 1],
            'risk_reject_threshold' => [0, 100, 1],
            'photo_retention_months' => [1, 24, 1],
        ];
    @endphp
    <div class="card admin-settings">
        <form id="save-settings" action="{{ route('admin.settings.update') }}" method="post" hidden>@csrf</form>
        @foreach ($fields as $key => [$label, $description])
            @php
                $value = old($key);
                $value = is_scalar($value) ? (string) $value : $settings[$key];
                $attributes = $errors->has($key) ? $key.'-help '.$key.'-error' : $key.'-help';
            @endphp
            <div class="settings-row">
                <div class="settings-copy">
                    <label for="{{ $key }}">{{ $label }}</label>
                    <small id="{{ $key }}-help">{{ $description }}</small>
                </div>
                <div class="settings-controls">
                    @if ($key === 'wfh_allowed')
                        <select id="{{ $key }}" name="{{ $key }}" form="save-settings" aria-describedby="{{ $attributes }}" aria-invalid="{{ $errors->has($key) ? 'true' : 'false' }}">
                            <option value="1" @selected($value === '1')>Ya</option>
                            <option value="0" @selected($value === '0')>Tidak</option>
                        </select>
                    @else
                        <input id="{{ $key }}" name="{{ $key }}" form="save-settings" aria-describedby="{{ $attributes }}" aria-invalid="{{ $errors->has($key) ? 'true' : 'false' }}"
                            @if (isset($ranges[$key]))
                                type="number" min="{{ $ranges[$key][0] }}" max="{{ $ranges[$key][1] }}" step="{{ $ranges[$key][2] }}"
                            @else
                                type="time"
                            @endif
                            value="{{ $value }}" required>
                    @endif
                    @error($key)<p id="{{ $key }}-error" class="admin-field-error error">@include('partials.icon', ['icon' => 'info']) {{ $message }}</p>@enderror
                    <form action="{{ route('admin.settings.destroy', $key) }}" method="post">
                        @csrf
                        @method('DELETE')
                        <button class="settings-reset" type="submit" data-loading-text="Memulihkan..." aria-label="Pulihkan bawaan {{ strtolower($label) }}">@include('partials.icon', ['icon' => 'rotate-ccw']) Pulihkan bawaan</button>
                    </form>
                </div>
            </div>
        @endforeach
        <div class="settings-save"><button form="save-settings" class="primary" type="submit" data-loading-text="Menyimpan...">Simpan pengaturan</button></div>
    </div>
@endsection
