@extends('layout')
@section('title', 'Profil')
@section('page-icon', 'user')
@section('page-description', 'Data akun dan identitas Anda')
@section('content')
    <div class="profile-content">
        <section class="card profile-card profile-identity" aria-labelledby="profile-name">
            <div class="profile-portrait">
                @if ($photoUrl)
                    <img class="profile-photo" src="{{ $photoUrl }}" width="160" height="212" fetchpriority="high" alt="Foto wajah referensi">
                @else
                    <span class="profile-photo profile-initials" aria-hidden="true">{{ $initials }}</span>
                @endif
                @if ($isEmployee)
                    <p @class(['profile-face', 'profile-face-missing' => !$hasReference])>
                        @include('partials.icon', ['icon' => $hasReference ? 'check' : 'warning'])
                        {{ $hasReference ? 'Wajah terdaftar' : 'Wajah belum terdaftar' }}
                    </p>
                @endif
            </div>
            <div>
                <h2 class="profile-name" id="profile-name">{{ $name }}</h2>
                @if ($affiliation !== '')
                    <p class="profile-affiliation">{{ $affiliation }}</p>
                @endif
                <dl class="profile-fields">
                    @foreach ($fields as $label => $value)
                        <div class="profile-field">
                            <dt class="profile-label">{{ $label }}</dt>
                            <dd @class(['profile-value', 'profile-unfilled' => $value === null])>{{ $value ?? 'Belum diisi' }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($missing !== '' && $isEmployee)
                    <p class="profile-note">{{ $missing }} belum diisi. Hubungi admin untuk melengkapinya.</p>
                @elseif ($missing !== '')
                    <p class="profile-note">{{ $missing }} belum diisi. Lengkapi lewat menu <a href="{{ route('admin.employees.index') }}">Pegawai &amp; admin</a>.</p>
                @endif
            </div>
        </section>

        @if ($isEmployee)
            <section class="card profile-card" aria-labelledby="profile-locations">
                <h2 class="profile-title" id="profile-locations">Lokasi presensi</h2>
                <ul class="profile-locations" role="list">
                    @foreach ($offices as $office)
                        <li class="profile-location">
                            <span class="profile-label">Kantor</span>
                            <div>
                                <p class="profile-value">{{ $office['name'] }}</p>
                                <p class="profile-location-detail">{{ $office['condition'] }}</p>
                            </div>
                        </li>
                    @endforeach
                    @forelse ($wfhLocations as $location)
                        <li class="profile-location">
                            <span class="profile-label">WFH</span>
                            <div>
                                <p class="profile-value">{{ $location['name'] }}</p>
                                @if ($location['upcoming'])
                                    <span class="profile-upcoming">{{ $location['period'] }}</span>
                                @else
                                    <p class="profile-location-detail">Berlaku sekarang</p>
                                    <p class="profile-location-detail">{{ $location['period'] }}</p>
                                @endif
                            </div>
                        </li>
                    @empty
                        <li class="profile-location">
                            <span class="profile-label">WFH</span>
                            <p class="profile-location-detail">{{ $wfhAllowed ? 'Belum ada lokasi WFH. Presensi hanya di kantor.' : 'Presensi WFH sedang tidak diizinkan' }}</p>
                        </li>
                    @endforelse
                </ul>
            </section>
        @endif

        <div class="profile-security">
            <span>Kata sandi</span>
            <a class="button secondary profile-password" href="{{ route('password.edit') }}">Ganti kata sandi</a>
        </div>
    </div>
@endsection
