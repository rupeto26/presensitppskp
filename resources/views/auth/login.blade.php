@extends('layout')
@section('title', 'Masuk')
@push('vite')
    @vite('resources/js/login-map.js')
@endpush
@section('auth-heading')
    @include('partials.auth-brand')
    <p class="auth-intro">Login menggunakan akun Presensi Anda</p>
@endsection
@section('content')
    @isset($loginError)
        <p class="notice error" role="alert" tabindex="-1" autofocus>@include('partials.icon', ['icon' => 'info']) {{ $loginError }}</p>
    @endisset
    <form class="stack" action="{{ route('login') }}" method="post">
        @csrf
        <label>Nama pengguna <input name="username" value="{{ is_string(old('username')) ? old('username') : '' }}" autocomplete="username" autocapitalize="none" spellcheck="false" required></label>
        <label>Kata sandi <input name="password" type="password" autocomplete="current-password" required></label>
        <button class="primary" type="submit" data-loading-text="Memeriksa...">Masuk</button>
    </form>
@endsection
