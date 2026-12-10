<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#332C2B">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') | Presensi Ditjen PSKP</title>
    @include('partials.favicon')
    @unless (app()->runningUnitTests() && !file_exists(public_path('build/manifest.json')))
        @php
            Vite::useScriptTagAttributes(fn ($entry) => $entry === 'resources/js/app.js' ? ['blocking' => 'render'] : []);
        @endphp
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @stack('vite')
    @endunless
</head>
@php
    $layoutUser = auth()->user();
    $ready = $layoutUser && $layoutUser->is_active && !$layoutUser->must_change_password;
    $adminLayout = $ready && $layoutUser->role === 'admin';
    $authHeading = $__env->hasSection('auth-heading');
    $intro = !$authHeading ? null : match (true) {
        isset($loginError), $errors->any(), (bool) session()->getOldInput() => 'off',
        $layoutUser !== null => 'password',
        request()->isMethod('GET') => 'login',
        default => 'off',
    };
    $badge = ['logo' => 'pskp', 'size' => 72, 'standard' => 128, 'retina' => 256];
@endphp
<body @class(['app', 'app-shell' => $ready, 'auth-shell' => !$ready, 'auth-page' => $authHeading])>
    <div class="nav-progress" aria-hidden="true"></div>
    <a class="skip-link" href="#isi">Lewati ke isi</a>
    @if (!$authHeading && $ready)
        <header class="topbar">
            <button type="button" class="nav-toggle" aria-label="Menu utama" aria-controls="sidebar" aria-expanded="true" hidden>
                @include('partials.icon', ['icon' => 'menu'])
            </button>
            <div class="topbar-brand">
                @include('partials.brand-logos', ['size' => 40, 'standard' => 64, 'retina' => 128])
                <div class="brand-copy">
                    <span class="wordmark">Presensi Ditjen PSKP</span>
                    <span class="brand-description">Direktorat Jenderal Penanganan Sengketa dan Konflik Pertanahan</span>
                </div>
            </div>
            <details class="account-menu">
                <summary aria-label="Menu akun {{ $layoutUser->name }}">
                    <span class="account-avatar">@include('partials.icon', ['icon' => 'user'])</span>
                    <span class="account-name">{{ $layoutUser->name }}</span>
                    @include('partials.icon', ['icon' => 'chevron'])
                </summary>
                <div class="account-links">
                    <a href="{{ route('profil') }}">Profil</a>
                    <a href="{{ route('password.edit') }}">Ganti kata sandi</a>
                    <form action="{{ route('logout') }}" method="post">
                        @csrf
                        <button type="submit" data-loading-text="Sedang keluar...">Keluar</button>
                    </form>
                </div>
            </details>
        </header>
    @elseif (!$authHeading)
        <header class="topbar"><span class="wordmark">Presensi Ditjen PSKP</span></header>
    @endif
    <div class="page">
        @if ($ready)
            <aside class="sidebar" id="sidebar">
                @include('partials.admin-nav')
                <div class="sidebar-map" aria-hidden="true">
                    <img src="/images/peta-indonesia-titik.svg" alt="" width="468" height="176">
                </div>
            </aside>
            <div class="sidebar-backdrop" hidden></div>
        @endif
        @if ($authHeading)
            @if ($layoutUser)
                <p class="auth-title">Presensi Ditjen PSKP</p>
            @else
                <h1 class="auth-title">Presensi Ditjen PSKP</h1>
            @endif
        @endif
        <main id="isi" tabindex="-1" class="@yield('main-class')" @if ($authHeading) data-intro="{{ $intro }}" @endif>
            @if ($authHeading)
                <div class="auth-card-surface" aria-hidden="true"></div>
                <div class="auth-badge">
                    @include('partials.brand-logo', $badge + ['alt' => 'Logo Ditjen PSKP'])
                </div>
                <div class="auth-card-content">
                @yield('auth-heading')
            @elseif ($ready)
                <header class="page-header">
                    <span class="page-icon">@include('partials.icon', ['icon' => trim($__env->yieldContent('page-icon')) ?: 'info'])</span>
                    <div>
                        <h1>@yield('title')</h1>
                        @hasSection('page-description')
                            <p>@yield('page-description')</p>
                        @endif
                    </div>
                </header>
            @else
                <h1>@yield('title')</h1>
            @endif
            @if (session('success'))
                <div class="notice flash-success" data-flash>
                    <p role="status">{{ session('success') }}</p>
                    <button type="button" data-dismiss-flash hidden>Tutup</button>
                </div>
            @endif
            @if (isset($errors) && $errors->any())
                <ul class="notice error" role="alert"@if ($authHeading && !isset($loginError)) tabindex="-1" autofocus @endif>
                    @foreach ($errors->all() as $error)
                        <li>@if ($authHeading) @include('partials.icon', ['icon' => 'info']) @endif {{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            @yield('content')
            @if ($authHeading)
                </div>
            @endif
        </main>
    </div>
    @if ($authHeading)
        @include('partials.auth-backdrop')
        @if ($intro === 'login')
            <div class="auth-splash" aria-hidden="true" hidden>
                <div class="auth-badge">
                    @include('partials.brand-logo', $badge + ['alt' => ''])
                </div>
                <p class="auth-title">Presensi Ditjen PSKP</p>
                <div class="auth-splash-progress"></div>
            </div>
        @endif
    @endif
    <dialog id="action-dialog" aria-labelledby="action-title" aria-describedby="action-message">
        <span class="dialog-info" aria-hidden="true">@include('partials.icon', ['icon' => 'info'])</span>
        <h2 id="action-title"></h2>
        <p id="action-message" data-dialog-message></p>
        <img data-dialog-photo width="640" height="480" alt="Foto presensi" hidden>
        <p data-dialog-status role="status" hidden></p>
        <form method="dialog" class="actions">
            <button class="secondary" value="cancel" autofocus>Batal</button>
            <button class="danger" data-dialog-confirm value="confirm">Lanjutkan</button>
        </form>
    </dialog>
</body>
</html>
