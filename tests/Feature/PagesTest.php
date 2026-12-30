<?php

namespace Tests\Feature;

use App\Models\Office;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_location_v2_admin_markup_and_employee_location_privacy(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['name' => 'Admin Rahasia Wi-Fi', 'role' => 'admin', 'must_change_password' => false]);
        $employee = User::factory()->create(['must_change_password' => false, 'face_descriptor' => array_fill(0, 128, 0),
            'reference_photo_path' => UploadedFile::fake()->image('wajah.jpg')->store('reference-photos', 'local')]);
        $this->travelTo(now()->setDate(2026, 12, 16)->setTime(8, 0));
        $office = Office::create(['name' => 'Kantor', 'latitude' => 0, 'longitude' => 0, 'radius_m' => 100,
            'wifi_outage_until' => now()->subMinute()]);
        $office->ips()->create(['cidr' => '192.0.2.0/24', 'label' => 'Jaringan pertama']);
        $this->actingAs($admin)->get('/admin/kantor')->assertOk()->assertSeeText(['Wi-Fi', 'Normal'])
            ->assertSee('aria-label="Gangguan Wi-Fi"', false);
        $this->get('/admin/pegawai')->assertOk()->assertSee('data-drawer-open="wfh-'.$employee->id.'"', false)
            ->assertDontSee('data-drawer-open="wfh-'.$admin->id.'"', false);
        $this->get('/admin/setting')->assertOk()->assertSeeText('Izinkan presensi di lokasi WFH')
            ->assertSeeText('Jika tidak diizinkan, presensi hanya sah di kantor.')
            ->assertSee('name="max_gps_accuracy_office_m"', false)
            ->assertSeeText('Batas akurasi di Wi-Fi kantor (m)');
        $otherOffice = Office::create(['name' => 'Kantor lain', 'latitude' => 0, 'longitude' => 1, 'radius_m' => 100,
            'wifi_outage_until' => now()->addHour(), 'wifi_outage_reason' => 'Alasan gangguan rahasia', 'wifi_outage_by' => $admin->id]);
        $otherOffice->ips()->create(['cidr' => '198.51.100.0/24', 'label' => 'Jaringan kedua']);
        Office::create(['name' => 'Kantor nonaktif', 'latitude' => 0, 'longitude' => 2, 'radius_m' => 100, 'is_active' => false]);
        $coordinates = ['latitude' => 1, 'longitude' => 1, 'valid_from' => '2026-12-15'];
        $employee->wfhLocations()->create($coordinates + ['name' => 'Rumah sendiri']);
        $employee->wfhLocations()->create($coordinates + ['name' => 'Rumah nonaktif', 'is_active' => false]);
        User::factory()->create()->wfhLocations()->create($coordinates + ['name' => 'Rumah orang lain']);
        $employee->wfhLocations()->create(['name' => 'Rumah besok', 'valid_from' => '2026-12-17'] + $coordinates);
        $employee->wfhLocations()->create($coordinates + ['name' => 'Rumah kemarin', 'valid_until' => '2026-12-15']);
        $response = $this->actingAs($employee)->withServerVariables(['REMOTE_ADDR' => '192.0.2.16'])
            ->get('/presensi')->assertOk()->assertSee('Rumah sendiri')
            ->assertDontSee('Rumah nonaktif')->assertDontSee('Rumah orang lain')
            ->assertDontSee('Rumah besok')->assertDontSee('Rumah kemarin')
            ->assertDontSee(['Kantor nonaktif', '192.0.2.16', '192.0.2.0/24', '198.51.100.0/24',
                'Alasan gangguan rahasia', 'Admin Rahasia Wi-Fi', 'wifi_outage_until', 'wifi_outage_reason', 'wifi_outage_by']);
        preg_match('/<script type="application\/json" data-offices>(.*?)<\/script>/s', $response->getContent(), $matches);
        $offices = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([
            [$office->id, true, false],
            [$otherOffice->id, false, true],
        ], array_map(fn (array $office) => [$office['id'], $office['ip_is_office'], $office['wifi_outage']], $offices));
        $this->getJson('/presensi/status')->assertOk()->assertJsonCount(1, 'wfh_locations')
            ->assertJsonPath('wfh_locations.0.name', 'Rumah sendiri');
        app(\App\Services\SettingService::class)->update(['wfh_allowed' => false]);
        $this->get('/presensi')->assertOk()->assertDontSee('Rumah sendiri');
        $this->getJson('/presensi/status')->assertOk()->assertJsonPath('wfh_locations', []);
    }

    public function test_inner_shell_v6(): void
    {
        $employee = User::factory()->create(['must_change_password' => false]);
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);

        $response = $this->actingAs($employee)->get('/presensi')->assertOk()
            ->assertSeeText('Direktorat Jenderal Penanganan Sengketa dan Konflik Pertanahan')
            ->assertDontSee('page-footer')
            ->assertDontSeeText('Notifikasi');

        $this->assertMatchesRegularExpression(
            '/<header class="page-header">.*?Presensi Daring.*?Lakukan presensi dengan wajah dan lokasi Anda.*?<\/header>/s',
            $response->getContent(),
        );
        $this->assertMatchesRegularExpression(
            '/<aside\b[^>]*id="sidebar"[^>]*>.*?<img\b[^>]*peta-indonesia-titik\.svg"[^>]*alt=""[^>]*>.*?<\/aside>/s',
            $response->getContent(),
        );

        $this->actingAs($admin)->get('/rekap')->assertOk()
            ->assertSeeText('Riwayat presensi pegawai per periode');
    }

    public function test_presensi_v9_markup(): void
    {
        Storage::fake('local');
        $employee = User::factory()->create([
            'must_change_password' => false,
            'face_descriptor' => array_fill(0, 128, 0),
            'reference_photo_path' => UploadedFile::fake()->image('wajah.jpg')->store('reference-photos', 'local'),
        ]);

        $this->actingAs($employee)->get('/presensi')->assertOk()
            ->assertSee(['data-max-gps-accuracy="150"', 'data-max-gps-accuracy-office="500"'], false)
            ->assertSee(['data-step-chip', 'data-distance-box', 'data-block-retry', 'alt="Foto referensi"'], false)
            ->assertSeeInOrder(['data-distance-box', 'data-map role', 'Jaringan', 'data-network', 'Akurasi', 'data-accuracy'], false)
            ->assertDontSee(['attendance-summary', 'attendance-reference', 'data-summary-'])
            ->assertDontSeeText(['Ikuti instruksi gerakan kepala', 'Lokasi Anda saat ini :'])
            ->assertSeeText([
                'Memeriksa lokasi',
                'Lokasi',
            ]);

        $employee->update(['reference_photo_path' => null]);
        $this->get('/presensi')->assertOk()
            ->assertSeeText('Wajah referensi belum didaftarkan. Hubungi admin.')
            ->assertDontSee(['data-accuracy', 'data-camera-stage']);
    }

    public function test_inner_pages_use_cards_v6(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $response = $this->actingAs($admin)->get('/rekap')->assertOk();
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $cards = '//*[@id="isi"]/*[contains(concat(" ", normalize-space(@class), " "), " card ")]';

        $this->assertCount(2, $xpath->query($cards));
        $this->assertCount(1, $xpath->query($cards.'[self::form]//input[@name="start_date"]'));
        $this->assertCount(1, $xpath->query($cards.'//table'));
        $this->assertCount(1, $xpath->query('//header[@class="page-header"]/span[@class="page-icon"]/*[local-name()="svg"]'));

        foreach ([
            '/profil' => 'Data akun dan identitas Anda',
            '/admin/pegawai' => 'Kelola akun dan wajah referensi pegawai',
            '/admin/unit' => 'Kelola daftar unit kerja',
            '/admin/tipe-pegawai' => 'Kelola daftar tipe pegawai',
            '/admin/kantor' => 'Kelola lokasi dan radius kantor',
            '/admin/ip-kantor' => 'Kelola alamat IP jaringan kantor',
            '/admin/setting' => 'Atur ketentuan presensi',
        ] as $path => $description) {
            $this->get($path)->assertOk()->assertSeeText($description)->assertSee('class="card ', false);
        }

        $employee = User::factory()->create(['must_change_password' => false]);
        $this->actingAs($employee)->get('/beranda')->assertOk()
            ->assertSeeInOrder(['class="card identity', $employee->name, 'class="card today"', 'class="summary-item"'], false);
    }

    public function test_mobile_topbar_preserves_the_account_accessible_name(): void
    {
        $employee = User::factory()->create([
            'name' => 'Pegawai dengan nama yang sangat panjang',
            'must_change_password' => false,
        ]);

        $this->actingAs($employee)->get('/presensi')->assertOk()
            ->assertSee('class="brand-copy"', false)
            ->assertSee('aria-label="Menu akun '.$employee->name.'"', false);

        $styles = file_get_contents(resource_path('css/app.css'));
        $this->assertMatchesRegularExpression('/@media \(width < 640px\)\s*\{[^{}]*\.brand-copy\s*\{[^{}]*display:\s*none/', $styles);
        $this->assertMatchesRegularExpression('/@media \(width < 400px\)\s*\{[^{}]*\.account-name\s*\{[^{}]*display:\s*none/', $styles);
        $this->assertMatchesRegularExpression('/\.account-name\s*\{[^{}]*text-overflow:\s*ellipsis;[^{}]*white-space:\s*nowrap/', $styles);
        $this->assertMatchesRegularExpression('/\.topbar-brand img\s*\{[^{}]*width:\s*32px;[^{}]*height:\s*32px/', $styles);
    }

    public function test_presensi_reference_and_unavailable_location_markup(): void
    {
        Storage::fake('local');
        $employee = User::factory()->create([
            'must_change_password' => false,
            'face_descriptor' => array_fill(0, 128, 0),
            'reference_photo_path' => UploadedFile::fake()->image('wajah.jpg')->store('reference-photos', 'local'),
        ]);

        $response = $this->actingAs($employee)->get('/presensi')->assertOk()
            ->assertSeeInOrder(['camera-preview', route('reference.photo', $employee), 'alt="Foto referensi"'], false)
            ->assertDontSee(['reference-tooltip', 'reference-info', 'reference-caption'])
            ->assertDontSeeText('Foto ini dipakai untuk mencocokkan wajah Anda');
        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/class="distance-box location-empty">\s*<svg\b.*?<\/svg>\s*Lokasi belum tersedia\s*<\/p>/s', $html);
        $this->assertSame(1, substr_count($html, 'data-error role="alert"'));
        $this->assertMatchesRegularExpression('/class="camera-preview">.*?data-camera-error hidden>.*?data-error role="alert" tabindex="-1".*?data-retry>Ulangi/s', $html);

        $styles = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('.distance-box.location-empty { display: none; }', $styles);
        $this->assertStringContainsString('#attendance:has([data-camera-error]:not([hidden])) .attendance-location:has([data-location][hidden]) .location-empty', $styles);
    }

    public function test_A03_sidebar_only_offers_attendance_to_employees(): void
    {
        $employee = User::factory()->create(['must_change_password' => false]);
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);

        $this->actingAs($employee)->get('/rekap')->assertOk()->assertSeeText('Presensi Daring');
        $this->actingAs($admin)->get('/rekap')->assertOk()->assertDontSeeText('Presensi Daring');
    }

    public function test_sidebar_only_offers_profile_to_employees(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $employee = User::factory()->create(['must_change_password' => false]);
        $profileLink = '//a[@href="'.route('profil').'"]';
        $sidebar = '//nav[@aria-label="Menu utama"]';

        $response = $this->actingAs($admin)->get('/rekap')->assertOk();
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);

        $this->assertCount(1, $xpath->query($sidebar));
        $this->assertCount(1, $xpath->query('//details[@class="account-menu"]'.$profileLink.'[normalize-space()="Profil"]'));
        $this->assertCount(0, $xpath->query($sidebar.$profileLink), 'Sidebar admin masih memuat tautan Profil.');

        $response = $this->actingAs($employee)->get('/presensi')->assertOk();
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $this->assertCount(1, $xpath->query($sidebar.$profileLink.'[normalize-space()="Profil"]'));
    }

    public function test_login_and_home_display_institutional_branding(): void
    {
        $login = $this->get('/login');
        $employee = User::factory()->create(['must_change_password' => true]);
        $password = $this->actingAs($employee)->get('/ganti-password');
        $employee->update(['must_change_password' => false]);
        $home = $this->get('/beranda');

        foreach (['Masuk' => $login, 'Ganti kata sandi' => $password, 'Beranda' => $home] as $title => $response) {
            $response->assertOk()
                ->assertSee("<title>$title | Presensi Ditjen PSKP</title>", false)
                ->assertSeeInOrder(['alt="Logo Ditjen PSKP"', 'alt="Logo Kementerian ATR/BPN"'], false)
                ->assertSee('<link rel="icon" href="'.asset('favicon.ico').'">', false)
                ->assertSee('<link rel="apple-touch-icon" href="'.asset('apple-touch-icon.png').'">', false);
        }
    }

    public function test_login_page_uses_map_backdrop(): void
    {
        $map = '<img src="/images/peta-indonesia-titik.svg" alt="" width="468" height="176">';

        $this->get('/login')->assertOk()
            ->assertSee($map, false)
            ->assertSeeText('Login menggunakan akun Presensi Anda')
            ->assertSee('auth-page')
            ->assertSeeInOrder(['alt="Logo Ditjen PSKP"', 'alt="Logo Kementerian ATR/BPN"'], false);

        $employee = User::factory()->create(['must_change_password' => true]);
        $this->actingAs($employee)->get(route('password.edit'))->assertOk()
            ->assertSee('auth-page')
            ->assertSee('data-intro="password"', false)
            ->assertDontSee('class="auth-splash"', false)
            ->assertSee($map, false);
    }

    public function test_palette_uses_pskp_logo_colors(): void
    {
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        $styles = strtolower(file_get_contents(public_path('build/'.$manifest['resources/css/app.css']['file'])));
        $layout = file_get_contents(resource_path('views/layout.blade.php'));

        foreach (['#332c2b', '#c8102e', '#fdd000', '#faf7f2'] as $color) {
            $this->assertTrue(str_contains($styles, $color), "Warna palet PSKP tidak ditemukan: $color");
        }

        foreach (['#2a3f54', '#337ab7', '#0066cc', '#3b9be0'] as $color) {
            $this->assertFalse(str_contains($styles, $color), "Warna lama masih ditemukan: $color");
        }

        $this->assertStringContainsString('<meta name="theme-color" content="#332C2B">', $layout);
    }

    public function test_login_badge_and_intro_markup(): void
    {
        $badge = '/<div class="auth-badge">.*?alt="Logo Ditjen PSKP"/s';
        $this->assertMatchesRegularExpression($badge, $this->get('/login')->assertOk()
            ->assertSee('data-intro="login"', false)
            ->assertSee('class="auth-splash" aria-hidden="true" hidden', false)
            ->assertSeeText('Kementerian ATR/BPN')->getContent());

        $employee = User::factory()->create(['must_change_password' => true]);
        $failed = $this->from('/login')->post('/login', ['username' => $employee->username, 'password' => 'kata-sandi-salah'])
            ->assertRedirect('/login')->assertSessionHasErrors('username');
        $session = config('session.cookie');
        $this->withCookie($session, $failed->getCookie($session)->getValue())->get('/login')->assertOk()
            ->assertSee('data-intro="off"', false)
            ->assertSee('role="alert" tabindex="-1" autofocus', false)
            ->assertDontSee('class="auth-splash"', false)
            ->assertSeeText('Nama pengguna atau kata sandi salah.');

        $this->withSession(['_old_input' => ['username' => $employee->username]])
            ->get('/login')->assertOk()->assertSee('data-intro="off"', false)
            ->assertSee('value="'.$employee->username.'"', false);
    }

    public function test_login_map_interaction_markup(): void
    {
        $marker = '<button type="button" class="auth-map-marker" aria-label="Kementerian ATR/BPN, Jakarta"';
        $login = $this->get('/login')->assertOk()
            ->assertSeeInOrder(['>Masuk</button>', $marker], false);

        $employee = User::factory()->create(['must_change_password' => true]);
        $password = $this->actingAs($employee)->get('/ganti-password')->assertOk()->assertSee($marker, false);
        $employee->update(['must_change_password' => false]);
        $report = $this->get('/rekap')->assertOk();
        $regularPassword = $this->get('/ganti-password')->assertOk();

        if (file_exists(public_path('build/manifest.json'))) {
            $script = '/<script\b[^>]*\bsrc="[^"]*\/login-map(?:-[^"]+)?\.js"[^>]*>/';
            foreach ([$login, $password] as $response) {
                $this->assertMatchesRegularExpression($script, $response->getContent());
            }
            foreach ([$report, $regularPassword] as $response) {
                $this->assertDoesNotMatchRegularExpression($script, $response->getContent());
            }
        }
    }

    public function test_login_parallax_markup(): void
    {
        $login = $this->get('/login')->assertOk();
        $path = resource_path('css/app.css');
        if (file_exists(public_path('build/manifest.json'))) {
            $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
            $path = public_path('build/'.$manifest['resources/css/app.css']['file']);
        }
        $styles = file_get_contents($path);

        $this->assertStringContainsString('104vw', $styles);
        $this->assertStringNotContainsString('min(92vw', $styles);
        $this->assertStringContainsString('--card-shadow-x', $styles);
        $this->assertMatchesRegularExpression(
            '/@media\s*\(prefers-reduced-motion:\s*reduce\)\s*\{\s*[^{}]*\.auth-map\b[^{}]*\.auth-lights\b[^{}]*\{[^{}]*animation:\s*none/',
            $styles,
        );
        $login->assertSee('class="auth-lights" aria-hidden="true"', false);
    }

    public function test_guest_and_employee_pages_render(): void
    {
        Storage::fake('local');
        $this->get('/login')->assertOk()->assertSeeText('Nama pengguna');
        $employee = User::factory()->create([
            'must_change_password' => true,
            'face_descriptor' => array_fill(0, 128, 0),
        ]);
        $this->actingAs($employee)->get('/ganti-password')->assertOk()->assertSeeText('kata sandi sementara');
        $this->get('/beranda')->assertRedirect('/ganti-password');
        $employee->update(['must_change_password' => false]);

        $this->get('/presensi')->assertOk()->assertSeeText('Wajah referensi belum didaftarkan. Hubungi admin.')
            ->assertDontSee('id="attendance"', false);
        $employee->update(['reference_photo_path' => UploadedFile::fake()->image('wajah.jpg')->store('reference-photos', 'local')]);
        $this->get('/presensi')->assertOk()->assertSeeText('Presensi Daring')->assertSee('alt="Foto referensi"', false)
            ->assertSee('id="attendance"', false)->assertSee(route('reference.photo', $employee));

        foreach (['/beranda' => 'Hari ini', '/rekap' => 'Rekap Presensi',
            '/profil' => 'Nama pengguna', '/ganti-password' => 'Simpan kata sandi'] as $path => $text) {
            $this->get($path)->assertOk()->assertSeeText($text);
        }
        $this->get('/admin/pegawai')->assertForbidden();
    }

    public function test_reference_photo_is_private_to_its_owner_and_admin(): void
    {
        Storage::fake('local');
        $path = UploadedFile::fake()->image('wajah.jpg')->store('reference-photos', 'local');
        $owner = User::factory()->create(['must_change_password' => false, 'reference_photo_path' => $path]);
        $other = User::factory()->create(['must_change_password' => false]);
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $url = route('reference.photo', $owner);

        $this->get($url)->assertRedirect('/login');
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->actingAs($owner)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($admin)->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_admin_pages_render(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));

        foreach (['/admin/pegawai' => 'Pegawai & admin', '/admin/unit' => 'Unit kerja',
            '/admin/tipe-pegawai' => 'Tipe pegawai', '/admin/kantor' => 'Radius',
            '/admin/ip-kantor' => 'IP Anda saat ini', '/admin/setting' => 'Ambang tolak risiko',
            '/rekap' => 'Unduh Lengkap', '/profil' => 'Pegawai & admin'] as $path => $text) {
            $this->get($path)->assertOk()->assertSeeText($text);
        }
    }

    public function test_layout_loads_motion_styles_and_admin_pages_render_responsive_controls(): void
    {
        $styles = file_get_contents(resource_path('css/app.css'));
        $this->assertMatchesRegularExpression('/@view-transition\s*\{\s*navigation:\s*auto;/', $styles);
        $this->assertMatchesRegularExpression('/@media\s*\(prefers-reduced-motion:\s*reduce\)\s*\{[^}]*animation:\s*none/', $styles);

        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        $report = $this->get('/rekap')->assertOk()
            ->assertSee('<table class="report-table" role="table" aria-label="Rekap Presensi">', false)
            ->assertSee('class="filter-toggle" data-filter-toggle', false)
            ->assertSee('class="primary" data-loading-text="Mencari..."', false);
        $this->assertSame(2, substr_count($report->getContent(), 'class="secondary" data-loading-text="Mengunduh..."'));

        if (file_exists(public_path('build/manifest.json'))) {
            $vite = app(\Illuminate\Foundation\Vite::class);
            $report->assertSee($vite->asset('resources/css/app.css'));
            $script = preg_quote($vite->asset('resources/js/app.js'), '/');
            $this->assertMatchesRegularExpression(
                '/<script\b(?=[^>]*\bblocking="render")(?=[^>]*\bsrc="'.$script.'")[^>]*>/',
                $report->getContent(),
            );
        }

        $this->get('/admin/pegawai')->assertOk()
            ->assertSee('role="row" data-mobile-card', false)
            ->assertSee('data-loading-text="Menyimpan..."', false);
    }

    public function test_menu_transition_markup(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $report = $this->actingAs($admin)->get('/rekap')->assertOk();
        $report->assertSee('<nav aria-label="Menu utama">', false);
        $this->assertMatchesRegularExpression(
            '/<a href="'.preg_quote(route('rekap.index'), '/').'"\s+aria-current="page"\s*>\s*<svg\b[^>]*>.*?<\/svg>\s*Rekap Presensi\s*<\/a>/s',
            $report->getContent(),
        );

        $styles = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('view-transition-name: nav-active', $styles);
        $this->assertStringContainsString(':active-view-transition-type(slide-down)', $styles);
        $this->assertStringContainsString(':active-view-transition-type(slide-up)', $styles);
        $this->assertSame(1, preg_match('/@media \(prefers-reduced-motion: reduce\) \{(.*?)^\}/ms', $styles, $reducedMotion));

        foreach (['group(nav-active)', 'old(page-content)', 'new(page-content)'] as $selector) {
            $this->assertMatchesRegularExpression(
                '/::view-transition-'.preg_quote($selector, '/').'[^{}]*\{[^{}]*animation:\s*none\b/',
                $reducedMotion[1],
            );
        }
    }

    public function test_nav_progress_markup(): void
    {
        $login = $this->get('/login')->assertOk();
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $report = $this->actingAs($admin)->get('/rekap')->assertOk();
        $progress = '<div class="nav-progress" aria-hidden="true"';

        $this->assertSame(1, substr_count($report->getContent(), $progress), 'Bilah progres pada halaman rekap.');
        $this->assertSame(1, substr_count($login->getContent(), $progress), 'Bilah progres pada halaman login.');
    }
}
