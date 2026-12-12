<nav aria-label="Menu utama">
    @foreach (['presensi.show' => ['Presensi Daring', 'face-scan'], 'rekap.index' => ['Rekap Presensi', 'calendar'], 'profil' => ['Profil', 'user']] as $route => [$label, $menuIcon])
        @continue($adminLayout && in_array($route, ['presensi.show', 'profil'], true))
        <a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif>
            @include('partials.icon', ['icon' => $menuIcon]) {{ $label }}
        </a>
    @endforeach
    @if ($adminLayout)
        <a href="{{ route('admin.employees.index') }}" @if(request()->routeIs('admin.employees.index')) aria-current="page" @endif>
            @include('partials.icon', ['icon' => 'users']) Pegawai &amp; admin
        </a>
        @foreach (['unit' => ['Unit kerja', 'building'], 'tipe-pegawai' => ['Tipe pegawai', 'list'], 'kantor' => ['Kantor', 'map-pin'], 'ip-kantor' => ['IP kantor', 'network'], 'hari-libur' => ['Hari Libur', 'calendar']] as $catalog => [$label, $menuIcon])
            <a href="{{ route('admin.catalog.index', $catalog) }}" @if (request()->route('catalog') === $catalog) aria-current="page" @endif>
                @include('partials.icon', ['icon' => $menuIcon]) {{ $label }}
            </a>
        @endforeach
        <a href="{{ route('admin.settings.index') }}" @if(request()->routeIs('admin.settings.index')) aria-current="page" @endif>
            @include('partials.icon', ['icon' => 'shield']) Pengaturan
        </a>
    @endif
</nav>
