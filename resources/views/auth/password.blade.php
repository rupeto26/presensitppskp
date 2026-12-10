@extends('layout')
@section('title', 'Ganti kata sandi')
@section('page-icon', 'shield')
@if (auth()->user()->must_change_password)
    @push('vite')
        @vite('resources/js/login-map.js')
    @endpush
    @section('auth-heading')
        <h1>Ganti kata sandi</h1>
        @include('partials.auth-brand')
    @endsection
@endif
@section('content')
    @if (auth()->user()->must_change_password)
        <p class="notice">Akun Anda memakai kata sandi sementara. Buat kata sandi baru sebelum membuka fitur Presensi.</p>
    @endif
    <form class="stack" action="{{ route('password.update') }}" method="post">
        @csrf
        <label>Kata sandi baru <input name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="password-help" required></label>
        <small id="password-help">Gunakan minimal delapan karakter.</small>
        <label>Ulangi kata sandi baru <input name="password_confirmation" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
        <button class="primary" type="submit" data-loading-text="Menyimpan...">Simpan kata sandi</button>
    </form>
    @if (auth()->user()->must_change_password)
        <form action="{{ route('logout') }}" method="post">@csrf <button class="secondary" type="submit" data-loading-text="Sedang keluar...">Keluar dari akun</button></form>
    @endif
@endsection
