<?php

namespace Tests\Feature;

use App\Models\EmployeeType;
use App\Models\Office;
use App\Models\OfficeIp;
use App\Models\Unit;
use App\Models\User;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_wfh_location_is_active_even_if_a_request_sends_false(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $employee = User::factory()->create();

        $this->actingAs($admin)->post("/admin/pegawai/{$employee->id}/lokasi-wfh", [
            'name' => 'Rumah', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 20,
            'valid_from' => '2026-12-11', 'is_active' => '0',
        ])->assertRedirect('/admin/pegawai')->assertSessionHasNoErrors();

        $this->assertTrue($employee->wfhLocations()->sole()->is_active);
    }

    public function test_admin_employee_and_report_query_counts_stay_constant_with_more_rows(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $unit = Unit::create(['name' => 'Unit uji']);
        $type = EmployeeType::create(['name' => 'Tipe uji']);
        $office = Office::create(['name' => 'Kantor uji', 'latitude' => 0, 'longitude' => 0, 'radius_m' => 100]);
        $createRows = function (int $count) use ($unit, $type, $office): void {
            foreach (User::factory()->count($count)->create(['unit_id' => $unit->id, 'employee_type_id' => $type->id]) as $user) {
                $locations = $user->wfhLocations()->createMany(array_fill(0, 5, [
                    'name' => 'Rumah', 'latitude' => 0, 'longitude' => 0, 'valid_from' => today('Asia/Jakarta'),
                ]));
                $user->attendances()->create([
                    'date' => today('Asia/Jakarta')->toDateString(), 'in_at' => '2026-12-11 08:00:00', 'in_mode' => 'WFH',
                    'in_wfh_location_id' => $locations->first()->id, 'out_at' => '2026-12-11 17:00:00', 'out_mode' => 'WFO',
                    'out_office_id' => $office->id,
                ]);
            }
        };
        $countQueries = function (string $url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $page = $this->get($url)->assertOk();
                $this->assertStringContainsString('Rumah', strip_tags($page->getContent()), $url);

                return count(DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        };

        $this->actingAs($admin);
        $createRows(1);
        $this->get('/rekap')->assertOk();
        $small = [$countQueries('/admin/pegawai'), $countQueries('/rekap')];
        $createRows(23);
        $this->assertSame($small, [$countQueries('/admin/pegawai'), $countQueries('/rekap')]);
    }

    public function test_wifi_outage_management(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $office = Office::create(['name' => 'Kantor', 'latitude' => 0, 'longitude' => 0, 'radius_m' => 100]);
        $url = "/admin/kantor/{$office->id}/gangguan-wifi";
        $this->travelTo(now()->setDate(2026, 12, 11)->setTime(12, 0));
        $this->actingAs($admin)->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->post($url, ['reason' => 'x'])->assertRedirect('/admin/kantor')->assertSessionHasErrors('reason')
            ->assertSessionHasInput('_form', 'wifi-'.$office->id);
        $page = $this->withCookie(config('session.cookie'), session()->getId())->get('/admin/kantor')->assertOk();
        $this->assertMatchesRegularExpression('/id="wifi-'.$office->id.'"[^>]*data-drawer-autoopen/', $page->getContent());
        $page->assertSee('name="_form" value="wifi-'.$office->id.'"', false);
        $this->post($url, ['reason' => 'Router rusak'])->assertRedirect('/admin/kantor')->assertSessionHas('highlight', $office->id);
        $this->assertSame('2026-12-11 23:59:59', $office->fresh()->wifi_outage_until->toDateTimeString());
        $this->assertDatabaseHas('office_wifi_outage_logs', ['action' => 'start', 'user_id' => $admin->id, 'reason' => 'Router rusak']);
        $this->get('/admin/kantor')->assertOk()->assertSeeText(['Gangguan s.d. 23.59', 'Akhiri gangguan', 'Router rusak', 'Mulai']);
        $this->delete($url)->assertRedirect('/admin/kantor');
        $this->assertNull($office->fresh()->wifi_outage_until);
        $this->assertDatabaseHas('office_wifi_outage_logs', ['action' => 'end', 'user_id' => $admin->id]);
        $this->post($url, ['reason' => 'Router masih rusak'])->assertRedirect('/admin/kantor');
        $this->travelTo(Carbon::parse('2026-12-11 16:59:58', 'UTC'));
        $this->get('/admin/kantor')->assertOk()->assertSeeText('Gangguan s.d. 23.59');
        $this->travel(2)->seconds();
        $this->get('/admin/kantor')->assertOk()->assertSeeText('Normal')->assertDontSeeText('Gangguan s.d. 23.59');
        $this->assertDatabaseCount('office_wifi_outage_logs', 3);
        $office->update(['is_active' => false]);
        $this->postJson($url, ['reason' => 'Router rusak'])->assertUnprocessable();
        $this->deleteJson($url)->assertUnprocessable();
        $this->actingAs(User::factory()->create(['must_change_password' => false]));
        $this->postJson($url, ['reason' => 'Router rusak'])->assertForbidden();
        $this->deleteJson($url)->assertForbidden();
    }

    public function test_validation_errors_render_without_raw_blade_text(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));

        $this->from('/admin/setting')->post('/admin/setting', ['jam_masuk' => '23:00'])
            ->assertRedirect('/admin/setting')->assertSessionHasErrors('jam_batas_masuk_keluar');

        $this->withCookie(config('session.cookie'), session()->getId())->get('/admin/setting')->assertOk()
            ->assertDontSee('request()->routeIs', false)
            ->assertSee('<ul class="notice error" role="alert">', false)
            ->assertSee('id="jam_batas_masuk_keluar-error"', false)
            ->assertSee('Jam masuk harus lebih awal dari batas jam masuk dan keluar');
    }

    public function test_admin_can_manage_catalogs_and_update_or_reset_settings(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        $office = ['name' => 'Kantor Utama', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100, 'is_active' => '1'];
        $this->post('/admin/kantor', $office)->assertRedirect('/admin/kantor');
        $officeId = Office::sole()->id;

        foreach ([
            'unit' => [Unit::class, ['name' => 'Teknis'], ['name' => 'Sekretariat']],
            'tipe-pegawai' => [EmployeeType::class, ['name' => 'Kontrak'], ['name' => 'PNS']],
            'ip-kantor' => [OfficeIp::class, ['office_id' => $officeId, 'cidr' => '2001:db8::/64', 'label' => 'Utama'], ['label' => 'Cadangan']],
        ] as $catalog => [$model, $initial, $updated]) {
            $url = '/admin/'.$catalog;
            $this->post($url, $initial)->assertRedirect($url);
            $id = $model::sole()->id;
            $this->get($url)->assertOk();
            $this->patch($url.'/'.$id, $updated + $initial)->assertRedirect($url);
            $this->assertDatabaseHas((new $model)->getTable(), $updated);
            $this->delete($url.'/'.$id)->assertRedirect($url);
            $this->assertDatabaseCount((new $model)->getTable(), 0);
        }
        $this->get('/admin/kantor')->assertOk();
        $this->patch('/admin/kantor/'.$officeId, ['is_active' => '0'] + $office)->assertRedirect('/admin/kantor');
        $this->assertFalse(Office::sole()->is_active);
        $this->delete('/admin/kantor/'.$officeId)->assertRedirect('/admin/kantor');
        $this->assertDatabaseCount('offices', 0);

        $settings = app(SettingService::class);
        $this->assertSame('08:15', $settings->all()['jam_masuk']);
        $this->get('/admin/setting')->assertOk();
        $this->post('/admin/setting', ['jam_masuk' => '08:00'] + SettingService::DEFAULTS)->assertRedirect('/admin/setting');
        $this->assertSame('08:00', $settings->all()['jam_masuk']);
        $this->patch('/admin/setting', ['jam_pulang' => '16:00'])->assertRedirect('/admin/setting');
        $this->assertSame('16:00', $settings->all()['jam_pulang']);
        $this->delete('/admin/setting/jam_masuk')->assertRedirect('/admin/setting');
        $this->assertSame('08:15', $settings->all()['jam_masuk']);
    }

    public function test_admin_can_manage_employee_credentials_and_reference_face(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        $fields = ['name' => 'Siti', 'username' => 'SITI', 'is_active' => '1'];
        $this->post('/admin/pegawai', $fields)->assertRedirect('/admin/pegawai');
        $employee = User::where('role', 'pegawai')->sole();
        $url = '/admin/pegawai/'.$employee->id;
        $this->assertSame('siti', $employee->username);
        $this->assertTrue(Hash::check(User::DEFAULT_PASSWORD, $employee->password));
        $this->get('/admin/pegawai')->assertOk()->assertSee('Siti');
        $this->patch($url, ['name' => 'Siti Baru'] + $fields)->assertRedirect('/admin/pegawai');

        $face = [
            'reference_photo' => UploadedFile::fake()->image('referensi.jpg'),
            'face_descriptor' => json_encode(array_fill(0, 128, 0.25)),
        ];
        $this->post($url.'/wajah', ['face_descriptor' => '[0]'] + $face, ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('face_descriptor');
        $this->post($url.'/wajah', $face)->assertRedirect('/admin/pegawai');
        $employee->refresh();
        Storage::disk('local')->assertExists($employee->reference_photo_path);
        $this->assertSame(array_fill(0, 128, 0.25), $employee->face_descriptor);
        $previousPhoto = $employee->reference_photo_path;
        $this->post($url.'/wajah', ['reference_photo' => UploadedFile::fake()->image('baru.jpg')] + $face, ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('message', 'Wajah referensi berhasil disimpan.');
        $employee->refresh();
        Storage::disk('local')->assertMissing($previousPhoto)->assertExists($employee->reference_photo_path);

        $employee->update(['password' => 'sandi-sudah-diganti', 'must_change_password' => false]);
        $this->post($url.'/reset-password')->assertRedirect('/admin/pegawai');
        $this->assertTrue($employee->fresh()->must_change_password);
        $this->assertTrue(Hash::check(User::DEFAULT_PASSWORD, $employee->fresh()->password));
        $this->delete($url)->assertRedirect('/admin/pegawai');
        Storage::disk('local')->assertMissing($employee->reference_photo_path);
        $this->assertModelMissing($employee);
    }

    public function test_invalid_catalog_edits_and_missing_delete_or_reset_targets_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $officeFields = ['name' => 'Kantor Utama', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 150, 'is_active' => true];
        $office = Office::create($officeFields);
        $ipFields = ['office_id' => $office->id, 'label' => 'Jaringan kantor', 'cidr' => '192.0.2.0/24'];
        $this->actingAs($admin);

        foreach ([
            'unit' => [Unit::create(['name' => 'Sekretariat']), ['name' => ''], 'name'],
            'tipe-pegawai' => [EmployeeType::create(['name' => 'Kontrak']), ['name' => ''], 'name'],
            'kantor' => [$office, ['latitude' => -91] + $officeFields, 'latitude'],
            'ip-kantor' => [OfficeIp::create($ipFields), ['cidr' => '192.0.2.0/33'] + $ipFields, 'cidr'],
        ] as $catalog => [$record, $invalid, $field]) {
            $before = $record->fresh()->getRawOriginal();
            $this->patchJson('/admin/'.$catalog.'/'.$record->id, $invalid)->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->assertSame($before, $record->fresh()->getRawOriginal());
            $this->deleteJson('/admin/'.$catalog.'/999999')->assertNotFound();
        }
        $this->deleteJson('/admin/setting/tidak-ada')->assertNotFound();
        $this->postJson('/admin/pegawai/999999/reset-password')->assertNotFound();
    }

    public function test_seeder_creates_defaults_and_office_idempotently(): void
    {
        $this->seed();
        $settings = app(SettingService::class);
        $settings->update(['jam_masuk' => '07:45', 'wfh_allowed' => '0']);
        $this->seed();
        $this->assertSame('07:45', $settings->all()['jam_masuk']);
        $this->assertSame('0', $settings->all()['wfh_allowed']);
        $this->assertSame(['Kontrak', 'Programmer'], EmployeeType::orderBy('name')->pluck('name')->all());
        $this->assertDatabaseCount('settings', 10);
        $this->assertDatabaseCount('users', 1);
        $office = Office::sole();
        $this->assertSame('Kementerian ATR/BPN', $office->name);
        $this->assertSame(-6.2380009, $office->latitude);
        $this->assertSame(106.7987969, $office->longitude);
        $this->assertSame(200, (int) $office->radius_m);
        $this->assertTrue($office->is_active);
        $this->assertSame(['103.217.146.246/32' => 'Jaringan kantor'], $office->ips()->pluck('label', 'cidr')->all());
        $this->assertDatabaseCount('units', 0);

        $legacyType = EmployeeType::create(['name' => 'PNS']);
        $employee = User::factory()->create(['employee_type_id' => $legacyType->id]);

        $this->app->instance('env', 'local');
        try {
            $this->seed();
            $this->seed();
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertTrue($employee->refresh()->employeeType->is($legacyType));
        $this->assertEquals([
            '103.217.146.246/32' => 'Jaringan kantor',
            '127.0.0.1/32' => 'Lokal (khusus pengembangan)',
            '::1/128' => 'Lokal (khusus pengembangan)',
        ], $office->ips()->pluck('label', 'cidr')->all());
    }
}
