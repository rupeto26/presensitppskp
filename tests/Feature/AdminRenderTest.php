<?php

namespace Tests\Feature;

use App\Models\EmployeeType;
use App\Models\Office;
use App\Models\Unit;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $location = $employee->wfhLocations()->create(['name' => 'Rumah Jakarta', 'latitude' => -6.31, 'longitude' => 106.82]);
        $deleted = $unassigned->wfhLocations()->create(['name' => 'Lokasi lama'] + $coordinates);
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
        $dom = new DOMDocument;
        $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $xpath = new DOMXPath($dom);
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
}
