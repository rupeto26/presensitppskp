@extends('layout')
@section('title', 'Profil')
@section('page-icon', 'user')
@section('page-description', 'Data akun dan identitas Anda')
@section('content')
    @php($person = auth()->user()->loadMissing(['unit', 'employeeType']))
    <section class="card profile-card" aria-labelledby="profile-name">
        <div class="identity">
            @include('partials.avatar')
            <div>
                <h2 id="profile-name">{{ $person->name }}</h2>
                <dl>
                    <dt>Unit kerja</dt>
                    <dd>{{ $person->unit?->name ?? 'Belum ditetapkan' }}</dd>
                </dl>
            </div>
        </div>
        <dl class="key-values">
            <div><dt>Nama pengguna</dt><dd>{{ $person->username }}</dd></div>
            <div><dt>NIK</dt><dd>{{ (auth()->user()->role === 'admin' ? $person->nik : $person->maskedNik()) ?? 'Belum diisi' }}</dd></div>
            <div><dt>Tipe pegawai</dt><dd>{{ $person->employeeType?->name ?? 'Belum ditetapkan' }}</dd></div>
            <div><dt>Alamat surel</dt><dd>{{ $person->email ?? 'Belum diisi' }}</dd></div>
        </dl>
    </section>
@endsection
