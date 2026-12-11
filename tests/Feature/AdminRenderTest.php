<?php

namespace Tests\Feature;

use App\Models\EmployeeType;
use App\Models\Office;
use App\Models\Unit;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_populated_pages_render_with_valid_control_targets_and_drawer_forms(): void
    {
        $this->withoutExceptionHandling();
        $this->travelTo(now()->setDate(2026, 12, 11)->setTime(12, 0));
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $unit = Unit::create(['name' => 'Sekretariat']);
        $type = EmployeeType::create(['name' => 'Kontrak']);
        $employee = User::factory()->create(['unit_id' => $unit->id, 'employee_type_id' => $type->id]);
        $unassigned = User::factory()->create(['unit_id' => null, 'employee_type_id' => null, 'must_change_password' => false]);
        $coordinates = ['latitude' => -6.2380009, 'longitude' => 106.7987969, 'radius_m' => 150];
        $office = Office::create(['name' => 'Kantor Utama'] + $coordinates);
        $office->ips()->create(['cidr' => '192.0.2.0/24', 'label' => 'Jaringan kantor']);
        $withoutIp = Office::create(['name' => 'Kantor Cabang'] + $coordinates);
        $location = $employee->wfhLocations()->create(['name' => 'Rumah Jakarta', 'latitude' => -6.31, 'longitude' => 106.82, 'valid_from' => today()]);
        $deleted = $unassigned->wfhLocations()->create(['name' => 'Lokasi lama', 'valid_from' => today()] + $coordinates);
        $employee->attendances()->create([
            'date' => now()->toDateString(), 'in_at' => now()->setTime(8, 0), 'in_mode' => 'WFO',
            'in_office_id' => $office->id, 'in_ip_is_office' => true, 'in_distance_m' => 20,
            'out_at' => now()->setTime(17, 0), 'out_mode' => 'WFH', 'out_wfh_location_id' => $location->id,
        ]);
        $unassigned->attendances()->create([
            'date' => now()->subDay()->toDateString(), 'in_at' => now()->subDay()->setTime(8, 0),
            'in_mode' => 'WFO', 'in_office_id' => $withoutIp->id, 'in_wifi_outage' => true, 'in_risk_score' => 40,
        ]);
        $unassigned->attendances()->create([
            'date' => now()->toDateString(), 'in_at' => now()->setTime(8, 0),
            'in_mode' => 'WFH', 'in_wfh_location_id' => $deleted->id,
        ]);
        $deleted->delete();

        $this->actingAs($admin)->post('/admin/kantor/'.$withoutIp->id.'/gangguan-wifi', ['reason' => 'Router sedang diganti'])
            ->assertRedirect('/admin/kantor');

        $pages = [
            '/admin/pegawai' => [$employee->name, $unassigned->name, 'Rumah Jakarta', 'Belum ada lokasi WFH.'],
            '/admin/unit' => ['Sekretariat'], '/admin/tipe-pegawai' => ['Kontrak'],
            '/admin/kantor' => ['Kantor Utama', 'Kantor Cabang', 'Aktifkan mode gangguan', 'Akhiri gangguan', 'Router sedang diganti'],
            '/admin/ip-kantor' => ['192.0.2.0/24', 'Isi dengan IP saya'],
            '/admin/setting' => ['Simpan pengaturan', 'Pulihkan bawaan'],
            '/rekap' => ['WFH · Rumah Jakarta', 'IP luar, mode gangguan Wi-Fi', 'Tidak presensi keluar'],
            '/rekap?unit_id='.$unit->id.'&employee_type_id='.$type->id.'&user_id='.$employee->id => ['WFH · Rumah Jakarta'],
            '/rekap?risk_only=1' => ['IP luar, mode gangguan Wi-Fi'],
            '/profil' => [$admin->name], '/ganti-password' => ['Simpan kata sandi'],
        ];

        foreach ($pages as $path => $labels) {
            $response = $this->get($path)->assertOk()->assertSeeText($labels)->assertDontSee('Undefined');
            if ($path === '/rekap') {
                $response->assertDontSeeText('Lokasi lama');
            } elseif (str_contains($path, 'unit_id=')) {
                $response->assertDontSeeText('IP luar, mode gangguan Wi-Fi');
            } elseif ($path === '/rekap?risk_only=1') {
                $response->assertDontSeeText('WFH · Rumah Jakarta');
            }
            $this->assertControlTargets($response->getContent(), $path);
        }

        $this->actingAs($unassigned)->get('/beranda')->assertOk()->assertSeeText('Unit belum ditetapkan')
            ->assertSee('href="'.route('presensi.show').'"', false);
    }

    public function test_admin_home_has_no_action_pointing_to_employee_attendance(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $this->actingAs($admin)->get('/beranda')->assertOk()->assertDontSee('href="'.route('presensi.show').'"', false);
    }

    public function test_wfh_drawer_displays_validity_status_dates_and_current_count(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 16)->setTime(8, 0));
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $employee = User::factory()->create();
        $base = ['latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 300, 'valid_from' => '2026-12-15'];
        $locations = [
            'Rumah nonaktif' => ['is_active' => false, 'valid_from' => '2026-12-20'],
            'Rumah mendatang' => ['valid_from' => '2026-12-20'],
            'Rumah terbatas' => ['valid_until' => '2026-12-31'],
            'Rumah tetap' => [],
            'Rumah berakhir' => ['valid_until' => '2026-12-15'],
        ];
        foreach ($locations as $name => $dates) {
            $employee->wfhLocations()->create(['name' => $name] + $dates + $base);
        }

        $key = 'wfh-'.$employee->id;
        $response = $this->actingAs($admin)->get('/admin/pegawai')->assertOk()
            ->assertSeeText('Radius 300 m · 15 Des 2026 – 31 Des 2026')
            ->assertSeeText('Radius 300 m · Mulai 15 Des 2026, tanpa batas');
        $xpath = $this->xpath($response->getContent());
        $this->assertSame('2', trim($xpath->evaluate("string(//button[@data-drawer-open='$key']/span)")));
        $badges = $xpath->query("//dialog[@id='$key']//span[contains(@class, 'admin-badge')]");
        $this->assertSame(['Nonaktif', 'Mulai 20 Des', 's.d. 31 Des', 'Aktif', 'Berakhir'],
            array_map(fn ($badge) => trim($badge->textContent), iterator_to_array($badges)));

        $this->travelTo(Carbon::parse('2026-12-31 16:59:59', 'UTC'));
        $before = $this->xpath($this->get('/admin/pegawai')->assertOk()->getContent());
        $this->assertSame('3', trim($before->evaluate("string(//button[@data-drawer-open='$key']/span)")));
        $this->travel(1)->second();
        $after = $this->xpath($this->get('/admin/pegawai')->assertOk()->getContent());
        $this->assertSame('2', trim($after->evaluate("string(//button[@data-drawer-open='$key']/span)")));
    }

    public function test_wfh_drawer_renders_location_controls_and_restores_the_submitted_form(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $employee = User::factory()->create();
        $withoutLocation = User::factory()->create();
        Office::create(['name' => 'Kantor nonaktif', 'latitude' => -7, 'longitude' => 110, 'is_active' => false, 'radius_m' => 100]);
        Office::create(['name' => 'Kantor pertama', 'latitude' => -6.21, 'longitude' => 106.85, 'is_active' => true, 'radius_m' => 100]);
        Office::create(['name' => 'Kantor kedua', 'latitude' => -6.4, 'longitude' => 107, 'is_active' => true, 'radius_m' => 100]);
        $first = $employee->wfhLocations()->create([
            'name' => 'Rumah', 'latitude' => -6.3012345, 'longitude' => 106.8123456, 'radius_m' => 100, 'valid_from' => today(),
        ]);
        $second = $employee->wfhLocations()->create(['name' => 'Kos', 'latitude' => -6.32, 'longitude' => 106.82, 'valid_from' => today()]);
        $key = 'wfh-'.$employee->id;
        $editKey = $key.'-'.$second->id;
        $emptyKey = 'wfh-'.$withoutLocation->id;
        $add = "//form[@data-wfh-form='$key']";
        $edit = "//form[@data-wfh-form='$editKey']";
        $visibleFooter = "//dialog[@id='$key']//footer[not(@hidden)]";
        $page = '/admin/pegawai';

        $response = $this->actingAs($admin)->get($page)->assertOk()
            ->assertSee('class="drawer drawer-wide"', false)
            ->assertSeeText('-6.30123, 106.81235')
            ->assertSeeText('Belum ada lokasi WFH. Tambahkan titik rumah pegawai di bawah.');
        $xpath = $this->xpath($response->getContent());
        foreach (['latitude', 'longitude'] as $field) {
            $this->assertSame(1, $xpath->query("$add//input[@name='$field' and @type='hidden' and @value='']")->length);
        }
        $this->assertSame(3, $xpath->query("$add//button[@type='button' and @data-wfh-name and @aria-pressed]")->length);
        $this->assertSame(4, $xpath->query("$add//button[@type='button' and @data-wfh-radius and @aria-pressed]")->length);
        $this->assertSame(1, $xpath->query("$add//button[@data-wfh-radius='100' and @aria-pressed='true']")->length);
        $this->assertSame(today('Asia/Jakarta')->toDateString(), $xpath->evaluate("string($add//input[@name='valid_from' and @required]/@value)"));
        $this->assertSame(1, $xpath->query("$add//input[@name='valid_until' and @type='date' and @value='']")->length);
        $this->assertSame(4, $xpath->query("$add//button[@data-wfh-preset and @aria-pressed]")->length);
        $this->assertSame(1, $xpath->query("$add//button[@data-wfh-preset='open' and @aria-pressed='true']")->length);
        $this->assertSame(1, $xpath->query("$add//input[@name='is_active' and @type='hidden' and @value='1']")->length);
        $this->assertSame(0, $xpath->query("$add//input[@role='switch']")->length);
        $this->assertSame(1, $xpath->query("$edit//input[@name='is_active' and @type='checkbox' and @role='switch']")->length);
        $this->assertSame('Simpan lokasi', trim($xpath->evaluate("string($visibleFooter/button[@form='$key-form'])")));
        $this->assertSame((string) $first->latitude, $xpath->evaluate("string($add//*[@data-center-lat]/@data-center-lat)"));
        $this->assertSame('-6.32', $xpath->evaluate("string($edit//*[@data-center-lat]/@data-center-lat)"));
        $this->assertSame('-6.21', $xpath->evaluate("string(//form[@data-wfh-form='$emptyKey']//*[@data-center-lat]/@data-center-lat)"));

        $url = "$page/{$employee->id}/lokasi-wfh";
        $valid = ['name' => 'Rumah baru', 'latitude' => '-6.2712345', 'longitude' => '106.8912345', 'radius_m' => '237', 'is_active' => '1',
            'valid_from' => '2026-12-20', 'valid_until' => '2026-12-19'];
        $this->post($url, array_replace($valid, ['latitude' => '91', 'longitude' => '181']))
            ->assertRedirect($page)->assertSessionHasErrors(['latitude', 'longitude', 'valid_until']);
        $xpath = $this->xpath($this->withCookie(config('session.cookie'), session()->getId())->get($page)->getContent());
        $this->assertSame(1, $xpath->query("//dialog[@id='$key' and @data-drawer-autoopen]")->length);
        foreach (['latitude' => '91', 'longitude' => '181'] as $field => $value) {
            $this->assertSame(1, $xpath->query("{$add}[not(@hidden)]//input[@name='$field' and @value='$value']")->length);
            $error = $xpath->query("$add//*[@data-wfh-map]/following-sibling::p[@id='$key-$field-error']");
            $this->assertSame(1, $error->length, "Pesan kesalahan $field di bawah peta");
            $this->assertNotSame('', trim($error->item(0)->textContent));
        }

        $this->patch("$url/{$second->id}", array_replace($valid, ['name' => '', 'is_active' => '0']))
            ->assertRedirect($page)->assertSessionHasErrors(['name', 'valid_until']);
        $response = $this->get($page)->assertSeeText('Titik: -6.27123, 106.89123');
        $xpath = $this->xpath($response->getContent());
        $this->assertSame(1, $xpath->query("//dialog[@id='$key' and @data-drawer-autoopen]")->length);
        foreach (['latitude', 'longitude', 'radius_m', 'valid_from', 'valid_until'] as $field) {
            $this->assertSame($valid[$field], $xpath->evaluate("string({$edit}[not(@hidden)]//input[@name='$field']/@value)"));
        }
        $this->assertSame(1, $xpath->query("$edit//input[@name='valid_until' and @aria-describedby='$editKey-valid_until-error']")->length);
        $this->assertSame(0, $xpath->query("$edit//input[@role='switch' and @checked]")->length);
        $this->assertSame('100', $xpath->evaluate("string({$add}[@hidden]//input[@name='radius_m']/@value)"));
        $this->assertSame('Batal', trim($xpath->evaluate("string($visibleFooter/button[@data-wfh-edit='$key'])")));
        $this->assertSame('Simpan perubahan', trim($xpath->evaluate("string($visibleFooter/button[@form='$editKey-form'])")));
    }

    public function test_employee_search_matches_name_username_or_nik_and_keeps_query_on_page_two(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Administrator', 'must_change_password' => false]);
        foreach (range(1, 26) as $index) {
            User::factory()->create(['name' => sprintf('Petugas Arsip %02d', $index)]);
        }
        $employee = User::factory()->create(['name' => 'Petugas Lapangan', 'username' => 'lapangan.pusat', 'nik' => '3174014501900003']);

        $this->actingAs($admin)->get('/admin/pegawai')->assertOk()->assertSeeText('Administrator')->assertSeeText('Petugas Arsip 01');
        $first = $this->get('/admin/pegawai?cari=Arsip')->assertOk()->assertSeeText('Petugas Arsip 25')->assertDontSeeText('Petugas Arsip 26');
        $first->assertSee(route('admin.employees.index', ['cari' => 'Arsip', 'page' => 2]));
        $second = $this->get('/admin/pegawai?cari=Arsip&page=2')->assertOk()->assertSeeText('Petugas Arsip 26')->assertDontSeeText('Petugas Arsip 01');
        $this->assertControlTargets($second->getContent(), 'paginasi pegawai');
        foreach ([$employee->username, $employee->nik] as $search) {
            $this->get('/admin/pegawai?cari='.$search)->assertOk()->assertSeeText($employee->name)->assertDontSeeText('Petugas Arsip 01');
        }
        $this->get('/admin/pegawai?cari=tidak-ada')->assertOk()->assertSeeText('Tidak ada akun yang cocok dengan pencarian.');
    }

    private function assertControlTargets(string $html, string $page): void
    {
        $xpath = $this->xpath($html);
        $ids = [];
        foreach ($xpath->query('//*[@id]') as $element) {
            $id = $element->getAttribute('id');
            $this->assertArrayNotHasKey($id, $ids, "$page: id ganda $id");
            $ids[$id] = $element;
        }

        foreach (['data-drawer-open', 'popovertarget', 'aria-labelledby', 'aria-describedby', 'aria-controls', 'for', 'form'] as $attribute) {
            foreach ($xpath->query("//*[@$attribute]") as $element) {
                foreach (preg_split('/\s+/', trim($element->getAttribute($attribute))) as $id) {
                    $this->assertArrayHasKey($id, $ids, "$page: $attribute → $id");
                    if ($attribute === 'data-drawer-open') {
                        $this->assertSame('dialog', $ids[$id]->tagName, "$page: $id");
                    } elseif ($attribute === 'popovertarget') {
                        $this->assertTrue($ids[$id]->hasAttribute('popover'), "$page: $id");
                    }
                }
            }
        }

        foreach ($xpath->query('//dialog[contains(concat(" ", @class, " "), " drawer ")]') as $drawer) {
            $id = $drawer->getAttribute('id');
            $this->assertSame(1, $xpath->query("//*[@data-drawer-open='$id']")->length, "$page: pemicu $id");
            foreach ($xpath->query('.//form', $drawer) as $form) {
                $action = $form->getAttribute('action');
                $key = preg_replace('/^(catalog|employee)-/', '', $id);
                if (str_starts_with($id, 'wfh-') && preg_match('~/lokasi-wfh/(\d+)$~', $action, $match)) {
                    $key .= '-'.$match[1];
                }
                $fields = $xpath->query('.//input[@name="_form" and @type="hidden"]', $form);
                $this->assertSame(1, $fields->length, "$page: _form pada $action");
                $this->assertSame($key, $fields->item(0)->getAttribute('value'), "$page: _form pada $action");
                if ($form->hasAttribute('data-wfh-form')) {
                    $this->assertSame($key, $form->getAttribute('data-wfh-form'));
                }
                if ($form->hasAttribute('data-wfh-form') || ($page === '/admin/kantor' && str_starts_with($id, 'catalog-'))) {
                    $this->assertSame(1, $xpath->query('.//*[@data-office-map]', $form)->length, "$page: peta $action");
                }
            }
        }

        $maps = $xpath->query('//*[@data-office-map]');
        if ($page === '/admin/kantor' || str_starts_with($page, '/admin/pegawai')) {
            $this->assertNotEmpty($maps, "$page: tidak ada peta");
        }
        foreach ($maps as $map) {
            $this->assertSame(1, $xpath->query('ancestor::dialog', $map)->length, $page);
            $form = $xpath->query('ancestor::form[1]', $map)->item(0);
            $this->assertNotNull($form, $page);
            foreach (['.//*[@data-map-status]', './/*[@data-office-coordinates]', './/input[@name="latitude"]',
                './/input[@name="longitude"]', './/input[@name="radius_m"]'] as $selector) {
                $this->assertSame(1, $xpath->query($selector, $form)->length, "$page: $selector");
            }
        }
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

        return new DOMXPath($dom);
    }
}
