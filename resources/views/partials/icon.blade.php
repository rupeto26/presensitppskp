<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ $__env->hasSection('auth-heading') ? 2 : 1.75 }}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($icon)
        @case('menu')<path d="M3 5h18M3 12h18M3 19h18"/>@break
        @case('home')<path d="m3 10 9-7 9 7M5 9v12h14V9m-10 12v-7h6v7"/>@break
        @case('wifi-off')<path d="m3 3 18 18M2 8.8a16 16 0 0 1 3.5-2.1M10 5.4a16 16 0 0 1 12 3.4M5 12.5a11 11 0 0 1 4.3-2.1m4.3-.3a11 11 0 0 1 5.4 2.4M8.5 16a5.5 5.5 0 0 1 7 0M12 20h.01"/>@break
        @case('camera')<path d="M4 7h4l2-3h4l2 3h4a1 1 0 0 1 1 1v11H3V8a1 1 0 0 1 1-1Z"/><circle cx="12" cy="13" r="3"/>@break
        @case('clock')<circle cx="12" cy="12" r="9"/><path d="M12 6v6l4 2"/>@break
        @case('excel')<path d="M5 3h9l5 5v13H5zM14 3v6h5M9 12l6 6m0-6-6 6"/>@break
        @case('search')<circle cx="10" cy="10" r="6"/><path d="m15 15 5 5"/>@break
        @case('calendar')<rect x="4" y="6" width="16" height="15" rx="1"/><path d="M8 3v5m8-5v5M4 11h16m-12 4h1m3 0h1m3 0h1m-9 3h1m3 0h1"/>@break
        @case('chevron')<path d="m6 9 6 6 6-6"/>@break
        @case('info')<circle cx="12" cy="12" r="10"/><path d="M12 10.5v6m0-9v.1"/>@break
        @case('plus')<path d="M12 5v14M5 12h14"/>@break
        @case('pencil')<path d="m14 6 4 4M4 20l4.5-1 11-11a2.8 2.8 0 0 0-4-4l-11 11L4 20Z"/>@break
        @case('trash')<path d="M4 6h16M9 6V3h6v3m3 0-1 15H7L6 6m4 4v7m4-7v7"/>@break
        @case('more')<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>@break
        @case('x')<path d="m6 6 12 12M6 18 18 6"/>@break
        @case('rotate-ccw')<path d="M3 12a9 9 0 1 1 3 6.7M3 5v7h7"/>@break
        @case('check')<path d="m5 12 5 5 9-10"/>@break
        @case('warning')<path d="M12 3 2 21h20L12 3Zm0 6v5m0 3h.01"/>@break
        @case('face-scan')<path d="M3 8V3h5m8 0h5v5m0 8v5h-5m-8 0H3v-5m5-6h.01m8 0h.01M12 10v3m-3 3q3 3 6 0"/>@break
        @case('user')<circle cx="12" cy="8" r="3.5"/><path d="M5 21v-1a7 7 0 0 1 14 0v1"/>@break
        @case('users')<circle cx="9" cy="8" r="3"/><path d="M3 21v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6m2 3a5 5 0 0 1 3 5v2"/>@break
        @case('building')<path d="M3 21h18M5 21V3h14v18M9 7h1m4 0h1m-6 4h1m4 0h1m-6 10v-5h6v5"/>@break
        @case('map-pin')<path d="M20 10c0 6-8 11-8 11S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>@break
        @case('target')<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="3"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2"/>@break
        @case('shield')<path d="m12 3 8 3v5c0 5-3 8-8 10-5-2-8-5-8-10V6Zm-3 9 2 2 4-4"/>@break
        @case('network')<rect x="9" y="3" width="6" height="5" rx="1"/><rect x="3" y="16" width="6" height="5" rx="1"/><rect x="15" y="16" width="6" height="5" rx="1"/><path d="M12 8v4m-6 4v-4h12v4"/>@break
        @case('list')<path d="M8 5h12M8 12h12M8 19h12M4 5h.01M4 12h.01M4 19h.01"/>@break
    @endswitch
</svg>
