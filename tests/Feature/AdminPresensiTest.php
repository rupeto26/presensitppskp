<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Office;
use App\Models\Setting;
use App\Models\User;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AdminPresensiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $this->employee = User::factory()->create(['must_change_password' => false, 'face_descriptor' => array_fill(0, 128, 0)]);
        $this->employee->wfhLocations()->create(['name' => 'Rumah', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 150, 'valid_from' => today()]);
        $this->actingAs($this->admin);
        $this->travelTo(now()->setTime(8, 0));
    }

    public function test_S01_arrival_uses_new_start_time_immediately(): void
    {
        app(SettingService::class)->all();
        $this->patch('/admin/setting', ['jam_masuk' => '07:30'])->assertRedirect('/admin/setting');
        $this->assertDatabaseHas('settings', ['key' => 'jam_masuk', 'value' => '07:30']);
        $this->recordAt(7, 45)->assertOk()->assertJsonPath('attendance.late_minutes', 15);
    }

    public function test_S02_departure_uses_new_end_time(): void
    {
        $this->patch('/admin/setting', ['jam_pulang' => '16:00'])->assertRedirect('/admin/setting');
        $this->recordAt(16, 30)->assertOk()->assertJsonPath('attendance.early_leave_minutes', 0);
    }

    public function test_S03_new_cutoff_changes_attendance_side(): void
    {
        $this->patch('/admin/setting', ['jam_batas_masuk_keluar' => '10:00'])->assertRedirect('/admin/setting');
        $this->recordAt(10, 30)->assertOk()->assertJsonPath('side', 'out');
    }

    public function test_S04_invalid_time_formats_return_indonesian_errors(): void
    {
        $settings = app(SettingService::class);
        $settings->seedDefaults();
        foreach (['8:15', '25:00', '08:60', 'abc', ''] as $time) {
            $this->patchJson('/admin/setting', ['jam_masuk' => $time])->assertUnprocessable()
                ->assertJsonPath('errors.jam_masuk.0', $time === '' ? 'Jam masuk wajib diisi.' : 'Format jam masuk harus H:i.');
        }
        $this->assertSame('08:15', Setting::findOrFail('jam_masuk')->value);
    }

    public function test_S05_checks_combined_hours_and_rejects_invalid_resets(): void
    {
        $this->patch('/admin/setting', ['jam_masuk' => '07:00', 'jam_batas_masuk_keluar' => '08:00', 'jam_pulang' => '11:00'])
            ->assertRedirect('/admin/setting');
        foreach ([['jam_masuk' => '08:00'], ['jam_batas_masuk_keluar' => '11:00'], ['jam_pulang' => '07:59']] as $data) {
            $this->patchJson('/admin/setting', $data)->assertUnprocessable()->assertJsonValidationErrors('jam_batas_masuk_keluar');
        }
        $this->deleteJson('/admin/setting/jam_masuk')->assertUnprocessable()->assertJsonValidationErrors('jam_batas_masuk_keluar');
        $this->deleteJson('/admin/setting/jam_batas_masuk_keluar')->assertUnprocessable()->assertJsonValidationErrors('jam_batas_masuk_keluar');
        $this->assertSame('07:00', Setting::findOrFail('jam_masuk')->value);
        $this->assertSame('08:00', Setting::findOrFail('jam_batas_masuk_keluar')->value);
        $this->assertSame('11:00', Setting::findOrFail('jam_pulang')->value);
        $this->delete('/admin/setting/jam_pulang')->assertRedirect('/admin/setting')->assertSessionHasNoErrors();
        $this->assertSame('17:00', app(SettingService::class)->all()['jam_pulang']);
    }

    public function test_S06_face_threshold_accepts_only_numbers_in_range(): void
    {
        foreach ([0.29, 0.71, 'abc', '1e300'] as $value) {
            $this->patchJson('/admin/setting', ['face_threshold' => $value])->assertUnprocessable()->assertJsonValidationErrors('face_threshold');
        }
        $this->assertDatabaseCount('settings', 0);
        foreach (['0.30', '0.70'] as $value) {
            $this->patch('/admin/setting', ['face_threshold' => $value])->assertRedirect('/admin/setting')->assertSessionHasNoErrors();
            $this->assertEquals((float) $value, Setting::findOrFail('face_threshold')->value);
        }
    }

    public function test_S07_gps_accuracy_accepts_only_integers_in_range(): void
    {
        $keys = ['max_gps_accuracy_m', 'max_gps_accuracy_office_m'];
        foreach ([9, 1001, 10.5, '10.0', 'abc', true] as $value) {
            $this->patchJson('/admin/setting', array_fill_keys($keys, $value))->assertUnprocessable()->assertJsonValidationErrors($keys);
        }
        $this->assertDatabaseCount('settings', 0);
        foreach ([10, '1000'] as $value) {
            $this->patch('/admin/setting', array_fill_keys($keys, $value))->assertRedirect('/admin/setting')->assertSessionHasNoErrors();
            foreach ($keys as $key) {
                $this->assertSame((string) $value, Setting::findOrFail($key)->value);
            }
        }
    }

    public function test_S08_wfh_can_be_disabled_and_reenabled_immediately(): void
    {
        Office::create($this->officeFields());
        $this->employee->wfhLocations()->create(['name' => 'Rumah lain', 'latitude' => -6.3, 'longitude' => 106.8, 'valid_from' => today()]);
        $this->patch('/admin/setting', ['wfh_allowed' => '0'])->assertRedirect('/admin/setting');
        $this->recordAt(8, 0, ['latitude' => -6.3])->assertUnprocessable()->assertJsonValidationErrors('latitude');
        $this->assertDatabaseCount('attendances', 0);
        $this->actingAs($this->admin)->patch('/admin/setting', ['wfh_allowed' => '1'])->assertRedirect('/admin/setting');
        $this->recordAt(8, 0, ['latitude' => -6.3])->assertOk()->assertJsonPath('attendance.in_mode', 'WFH');
    }

    public function test_S09_invalid_field_or_hours_leaves_all_settings_unchanged(): void
    {
        app(SettingService::class)->seedDefaults();
        $before = Setting::pluck('value', 'key')->all();
        foreach ([['max_gps_accuracy_m' => -1], ['jam_masuk' => '12:00']] as $invalid) {
            $this->patchJson('/admin/setting', $invalid + ['face_threshold' => 0.55])->assertUnprocessable();
            $this->assertEquals($before, Setting::pluck('value', 'key')->all());
            $this->assertEquals($before, app(SettingService::class)->all());
        }
    }

    public function test_S10_update_and_reset_refresh_the_settings_cache(): void
    {
        $settings = app(SettingService::class);
        $this->assertSame('150', $settings->all()['max_gps_accuracy_m']);
        $this->patch('/admin/setting', ['max_gps_accuracy_m' => 75])->assertRedirect('/admin/setting');
        $this->get('/admin/setting')->assertOk()->assertViewHas('settings', fn ($values) => $values['max_gps_accuracy_m'] === '75');
        $this->delete('/admin/setting/max_gps_accuracy_m')->assertRedirect('/admin/setting');
        $this->get('/admin/setting')->assertOk()->assertViewHas('settings', fn ($values) => $values['max_gps_accuracy_m'] === '150');

        $this->patch('/admin/setting', ['max_gps_accuracy_office_m' => 100])->assertRedirect('/admin/setting')->assertSessionHasNoErrors();
        $this->get('/admin/setting')->assertOk()->assertViewHas('settings', fn ($values) => $values['max_gps_accuracy_office_m'] === '100');
        $this->delete('/admin/setting/max_gps_accuracy_office_m')->assertRedirect('/admin/setting');
        $this->get('/admin/setting')->assertOk()->assertViewHas('settings', fn ($values) => $values['max_gps_accuracy_office_m'] === '500');
    }

    public function test_S11_new_settings_leave_existing_attendance_minutes_intact(): void
    {
        $this->recordAt(8, 30)->assertOk()->assertJsonPath('attendance.late_minutes', 15);
        $this->recordAt(16, 30)->assertOk()->assertJsonPath('attendance.early_leave_minutes', 30);
        $this->actingAs($this->admin)->patch('/admin/setting', ['jam_masuk' => '09:00', 'jam_pulang' => '16:00'])
            ->assertRedirect('/admin/setting')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('attendances', ['late_minutes' => 15, 'early_leave_minutes' => 30]);
        $this->actingAs($this->employee)->get('/presensi/status')->assertOk()
            ->assertJsonPath('attendance.late_minutes', 15)->assertJsonPath('attendance.early_leave_minutes', 30);
    }

    public function test_S12_unknown_settings_are_ignored(): void
    {
        $this->patch('/admin/setting', ['extra' => 'abaikan'])->assertRedirect('/admin/setting')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('settings', 0);
        $this->patch('/admin/setting', ['extra' => 'abaikan', 'jam_masuk' => '07:45'])->assertRedirect('/admin/setting')->assertSessionHasNoErrors();
        $this->assertSame(['jam_masuk' => '07:45'], Setting::pluck('value', 'key')->all());
    }

    public function test_K01_created_office_is_used_on_next_attendance(): void
    {
        $this->post('/admin/kantor', $this->officeFields())->assertRedirect('/admin/kantor');
        $this->allowLocalIp(Office::sole());
        $this->recordAt(8)->assertOk()->assertJsonPath('attendance.in_office_id', Office::sole()->id)
            ->assertJsonPath('attendance.in_mode', 'WFO');
    }

    public function test_K02_rejects_invalid_office_fields_and_accepts_radius_limits(): void
    {
        foreach (['latitude' => [-91, 91], 'longitude' => [-181, 181], 'radius_m' => [-1, 0, 5001], 'name' => ['']] as $field => $values) {
            foreach ($values as $value) {
                $this->postJson('/admin/kantor', [$field => $value] + $this->officeFields())->assertUnprocessable()->assertJsonValidationErrors($field);
            }
        }
        $this->assertDatabaseCount('offices', 0);
        foreach ([1, 5000] as $radius) {
            $this->post('/admin/kantor', ['radius_m' => $radius] + $this->officeFields())->assertRedirect('/admin/kantor')->assertSessionHasNoErrors();
            $this->assertDatabaseHas('offices', ['radius_m' => $radius]);
        }
    }

    public function test_K03_inactive_office_is_excluded_but_remains_in_history(): void
    {
        $office = Office::create($this->officeFields());
        $this->allowLocalIp($office);
        $this->recordAt(8)->assertOk()->assertJsonPath('attendance.in_office_id', $office->id);
        $this->actingAs($this->admin)->patch('/admin/kantor/'.$office->id, ['is_active' => false] + $this->officeFields())
            ->assertRedirect('/admin/kantor')->assertSessionHasNoErrors();
        $this->recordAt(16)->assertOk()->assertJsonPath('attendance.out_office_id', null)->assertJsonPath('attendance.out_mode', 'WFH');
        $this->get('/rekap')->assertOk()->assertSeeText('Kantor uji')->assertSeeText("0\u{00A0}m");
    }

    public function test_K04_used_office_cannot_be_deleted(): void
    {
        $office = Office::create($this->officeFields());
        $this->allowLocalIp($office);
        $this->recordAt(8)->assertOk();
        $this->actingAs($this->admin)->deleteJson('/admin/kantor/'.$office->id)->assertUnprocessable()
            ->assertJsonPath('errors.record.0', 'Kantor sudah tercatat dalam presensi. Nonaktifkan kantor untuk mengeluarkannya dari pilihan presensi.');
        $this->assertModelExists($office);
        $this->assertSame($office->id, Attendance::sole()->in_office_id);
        $this->get('/rekap')->assertOk()->assertSeeText('Kantor uji')->assertSeeText("0\u{00A0}m");
    }

    public function test_K05_next_attendance_uses_the_updated_radius(): void
    {
        $office = Office::create($this->officeFields());
        $this->allowLocalIp($office);
        $this->recordAt(8, 0, ['latitude' => -6.201])->assertOk()->assertJsonPath('attendance.in_mode', 'WFH');
        $this->actingAs($this->admin)->patch('/admin/kantor/'.$office->id, ['radius_m' => 150] + $this->officeFields())
            ->assertRedirect('/admin/kantor')->assertSessionHasNoErrors();
        $this->recordAt(16, 0, ['latitude' => -6.201])->assertOk()->assertJsonPath('attendance.out_mode', 'WFO');
    }

    public function test_K06_no_active_office_allows_wfh_or_returns_a_validation_message(): void
    {
        Office::create(['is_active' => false] + $this->officeFields());
        $this->recordAt(8)->assertOk()->assertJsonPath('attendance.in_office_id', null)->assertJsonPath('attendance.in_mode', 'WFH');
        $this->actingAs($this->admin)->patch('/admin/setting', ['wfh_allowed' => 0])->assertRedirect('/admin/setting');
        $this->recordAt(16)->assertUnprocessable()->assertJsonValidationErrors('latitude');
        $this->assertNull(Attendance::sole()->out_at);
    }

    public function test_I01_valid_ipv4_and_ipv6_ranges_are_normalized_and_matched(): void
    {
        $office = Office::create($this->officeFields());
        foreach (['1.2.3.4' => '1.2.3.4/32', '1.2.3.5/32' => '1.2.3.5/32', '10.0.0.0/8' => '10.0.0.0/8', '10.1.2.3/8' => '10.1.2.3/8', '2001:db8::/32' => '2001:db8::/32', '::1/128' => '::1/128', '2001:0DB9::4' => '2001:db9::4/128'] as $input => $stored) {
            if ($input === '10.1.2.3/8') {
                $office->ips()->where('cidr', '10.0.0.0/8')->delete();
            }
            $this->post('/admin/ip-kantor', ['cidr' => $input, 'office_id' => $office->id, 'label' => 'Uji'])->assertRedirect('/admin/ip-kantor')->assertSessionHasNoErrors();
            $this->assertDatabaseHas('office_ips', ['office_id' => $office->id, 'cidr' => $stored]);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.100.2.3']);
        $this->recordAt(8)->assertOk()->assertJsonPath('attendance.in_ip_is_office', true);
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8::9']);
        $this->recordAt(16)->assertOk()->assertJsonPath('attendance.out_ip_is_office', true);
    }

    public function test_I02_invalid_addresses_and_prefixes_are_rejected(): void
    {
        $office = Office::create($this->officeFields());
        foreach (['1.2.3', '1.2.3.4/33', '2001:db8::/129', '1.2.3.4/-1', '::1/', 'abc', ''] as $input) {
            $this->postJson('/admin/ip-kantor', ['cidr' => $input, 'office_id' => $office->id, 'label' => 'Uji'])
                ->assertUnprocessable()->assertJsonValidationErrors('cidr');
        }
        $this->assertDatabaseCount('office_ips', 0);
    }

    public function test_I03_cidr_uniqueness_is_checked_after_normalization_per_office(): void
    {
        $office = Office::create($this->officeFields());
        $other = Office::create(['name' => 'Kantor kedua'] + $this->officeFields());
        $base = ['office_id' => $office->id, 'label' => 'Uji'];
        $this->post('/admin/ip-kantor', ['cidr' => '1.2.3.4/32'] + $base)->assertRedirect('/admin/ip-kantor')->assertSessionHasNoErrors();
        $this->postJson('/admin/ip-kantor', ['cidr' => '1.2.3.4'] + $base)->assertUnprocessable()->assertJsonValidationErrors('cidr');
        $this->post('/admin/ip-kantor', ['cidr' => '1.2.3.4', 'office_id' => $other->id] + $base)
            ->assertRedirect('/admin/ip-kantor')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('office_ips', 2);
    }

    public function test_phase7b_equivalent_subnets_cannot_duplicate_legacy_ranges(): void
    {
        $office = Office::create($this->officeFields());
        $other = Office::create($this->officeFields());
        foreach (['192.0.2.5/25' => '192.0.2.100/25', '2001:db8:12:0:7000::1/65' => '2001:db8:12:0:1000::2/65'] as $legacy => $equivalent) {
            $range = $office->ips()->create(['cidr' => $legacy, 'label' => 'Lama']);
            $this->postJson('/admin/ip-kantor', ['office_id' => $office->id, 'label' => 'Uji', 'cidr' => $equivalent])
                ->assertUnprocessable()->assertJsonValidationErrors('cidr');
            $this->patchJson('/admin/ip-kantor/'.$range->id, ['office_id' => $office->id, 'label' => 'Uji', 'cidr' => $equivalent])
                ->assertRedirect('/admin/ip-kantor');
            $this->postJson('/admin/ip-kantor', ['office_id' => $other->id, 'label' => 'Uji', 'cidr' => $equivalent])
                ->assertRedirect('/admin/ip-kantor');
        }
        $this->assertDatabaseCount('office_ips', 4);
    }

    public function test_phase7b_invalid_settings_reset_preserves_safe_list_redirect(): void
    {
        app(SettingService::class)->update(['jam_masuk' => '07:30', 'jam_batas_masuk_keluar' => '08:00']);
        $this->from('https://example.test/admin/setting')->delete('/admin/setting/jam_masuk')
            ->assertRedirect('/admin/setting')->assertSessionHasErrors('jam_batas_masuk_keluar');
        $this->assertSame('07:30', app(SettingService::class)->all()['jam_masuk']);
    }

    public function test_I04_deleted_ip_is_outside_on_next_attendance(): void
    {
        $office = Office::create($this->officeFields());
        $ip = $office->ips()->create(['cidr' => '203.0.113.9/32', 'label' => 'Uji']);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
        $this->recordAt(8)->assertOk()->assertJsonPath('attendance.in_ip_is_office', true);
        $this->actingAs($this->admin)->delete('/admin/ip-kantor/'.$ip->id)->assertRedirect('/admin/ip-kantor')->assertSessionHasNoErrors();
        $this->recordAt(16)->assertOk()->assertJsonPath('attendance.out_ip_is_office', false)
            ->assertJsonPath('attendance.out_mode', 'WFH');
        $this->get('/rekap')->assertOk()->assertSeeText('WFH')->assertDontSeeText('IP luar');
    }

    public function test_I05_ip_of_inactive_office_is_outside_even_when_gps_matches_an_active_office(): void
    {
        Office::create($this->officeFields());
        $inactive = Office::create(['name' => 'Kantor nonaktif', 'is_active' => false] + $this->officeFields());
        $inactive->ips()->create(['cidr' => '203.0.113.0/24', 'label' => 'Uji']);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
        $this->recordAt(8)->assertOk()->assertJsonPath('attendance.in_mode', 'WFH')->assertJsonPath('attendance.in_ip_is_office', false);
        $this->get('/rekap')->assertOk()->assertSeeText('WFH')->assertDontSeeText('IP luar');
    }

    public function test_P10_replacing_reference_changes_the_next_face_comparison(): void
    {
        $this->recordAt(8)->assertOk();
        $url = '/admin/pegawai/'.$this->employee->id.'/wajah';
        foreach ([0.125, 0.25] as $value) {
            $previous = $this->employee->fresh()->reference_photo_path;
            $descriptor = array_fill(0, 128, $value);
            $this->actingAs($this->admin)->post($url, [
                'face_descriptor' => $descriptor, 'reference_photo' => UploadedFile::fake()->image('wajah.jpg'),
            ])->assertRedirect('/admin/pegawai')->assertSessionHasNoErrors();
            $this->assertSame($descriptor, $this->employee->fresh()->face_descriptor);
            Storage::disk('local')->assertExists($this->employee->fresh()->reference_photo_path);
            if ($previous) {
                Storage::disk('local')->assertMissing($previous);
            }
        }
        $this->recordAt(16, 0, ['face_descriptor' => array_fill(0, 128, 0.125)])->assertUnprocessable()->assertJsonValidationErrors('face_descriptor');
        $this->recordAt(16, 0, ['face_descriptor' => array_fill(0, 128, 0.25)])->assertOk()->assertJsonPath('attendance.out_face_distance', 0);
    }

    public function test_P11_attendance_requires_a_reference_descriptor(): void
    {
        $this->employee->update(['face_descriptor' => null]);
        $this->recordAt(8)->assertUnprocessable()->assertJsonPath('errors.face_descriptor.0', 'Foto referensi belum didaftarkan.');
        $this->assertDatabaseCount('attendances', 0);
    }

    private function officeFields(): array
    {
        return ['name' => 'Kantor uji', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100, 'is_active' => true];
    }

    private function allowLocalIp(Office $office): void
    {
        $office->ips()->create(['cidr' => '127.0.0.1/32', 'label' => 'Lokal']);
    }

    private function recordAt(int $hour, int $minute = 0, array $overrides = []): TestResponse
    {
        $this->travelTo(now()->setTime($hour, $minute));

        return $this->actingAs($this->employee->fresh())->postJson('/presensi', $overrides + [
            'client_timezone' => 'Asia/Jakarta',
            'samples' => array_map(fn ($ts) => [
                'lat' => $overrides['latitude'] ?? -6.2,
                'lng' => $overrides['longitude'] ?? 106.8,
                'accuracy' => $overrides['accuracy'] ?? 20,
                'ts' => $ts,
            ], [1000, 4000, 9000]),
            'face_descriptor' => array_fill(0, 128, 0),
            'snapshot' => base64_encode(UploadedFile::fake()->image('foto.jpg')->getContent()),
        ]);
    }
}
