<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Permintaan gagal | Presensi Ditjen PSKP</title>
    @include('partials.favicon')
</head>
<body>
    <main>
        <h1>Kode @yield('code')</h1>
        <p>{{ match (trim($__env->yieldContent('code'))) {
            '403' => 'Anda tidak memiliki izin untuk mengakses halaman ini.',
            '404' => 'Halaman atau data tidak ditemukan.',
            '419' => 'Sesi permintaan berakhir. Muat ulang halaman dan coba lagi.',
            '429' => 'Terlalu banyak permintaan. Coba lagi nanti.',
            default => 'Permintaan gagal diproses. Silakan coba lagi.',
        } }}</p>
        <a href="{{ url('/') }}">Kembali ke halaman utama</a>
    </main>
</body>
</html>
