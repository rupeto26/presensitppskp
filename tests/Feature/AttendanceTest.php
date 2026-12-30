<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Office;
use App\Models\User;
use App\Services\GeoService;
use App\Services\IpMatcher;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_wfh_at_an_overlapping_office_uses_the_nearest_eligible_wfh_location_everywhere(): void
    {
        Storage::fake('local');
        $this->travelTo(now('Asia/Jakarta')->setTime(8, 0));
        $employee = $this->employee();
        Office::create(['name' => 'Kantor', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100]);
        $this->registerWfh($employee, -6.2005)->update(['radius_m' => 20]);
        $this->registerWfh($employee, -6.2008);
        $location = $this->registerWfh($employee, -6.2006);
        $location->update(['name' => 'Lokasi terpilih']);

        $this->actingAs($employee)->postJson('/presensi', $this->payload(['accuracy' => 151]))
            ->assertUnprocessable()->assertJsonValidationErrors('accuracy');
        $this->postJson('/presensi', $this->payload(['accuracy' => 150]))->assertOk()
            ->assertJsonPath('attendance.in_mode', 'WFH')
            ->assertJsonPath('attendance.in_wfh_location.name', $location->name);
        $this->getJson('/presensi/status')->assertOk()
            ->assertJsonPath('attendance.in_wfh_location.name', $location->name);
        $this->postJson('/presensi', $this->payload())->assertConflict()
            ->assertJsonPath('existing.wfh_location', $location->name)
            ->assertJsonPath('pending.wfh_location', $location->name);
        $this->postJson('/presensi', $this->payload(['confirm_overwrite' => true]))
            ->assertUnprocessable()->assertJsonValidationErrors('confirm_target');
        $this->travel(1)->day();
        $this->postJson('/presensi', $this->payload(['confirm_overwrite' => true]))
            ->assertUnprocessable()->assertJsonValidationErrors('confirm_target');
        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_wfh_location_must_be_valid_on_the_attendance_date(): void
    {
        Storage::fake('local');
        $employee = $this->employee();
        $this->actingAs($employee);
        $this->travelTo(Carbon::parse('2026-12-15 17:01:00', 'UTC'));
        $location = $employee->wfhLocations()->create([
            'name' => 'Rumah', 'latitude' => -6.2, 'longitude' => 106.8,
            'valid_from' => '2026-12-17',
        ]);

        $this->postJson('/presensi', $this->payload())->assertUnprocessable()->assertJsonValidationErrors('latitude');
        $location->update(['valid_from' => '2026-12-14', 'valid_until' => '2026-12-15']);
        $this->postJson('/presensi', $this->payload())->assertUnprocessable()->assertJsonValidationErrors('latitude');
        $this->assertDatabaseCount('attendances', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $location->update(['valid_from' => '2026-12-16', 'valid_until' => '2026-12-16']);
        $this->postJson('/presensi', $this->payload())->assertOk()
            ->assertJsonPath('attendance.in_wfh_location_id', $location->id);
        $this->assertSame('2026-12-16', Attendance::sole()->date->toDateString());

        $this->travel(1)->day();
        $location->update(['valid_until' => null]);
        $this->postJson('/presensi', $this->payload())->assertOk()
            ->assertJsonPath('attendance.in_wfh_location_id', $location->id);
    }

    public function test_location_v2_office_ip_outage_expiry_and_risk(): void
    {
        Storage::fake('local');
        $this->actingAs($this->employee())->withServerVariables(['REMOTE_ADDR' => '192.0.2.4']);
        $this->travelTo(now()->setDate(2026, 12, 11)->setTime(8, 0));
        $office = Office::create(['name' => 'Kantor B', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100]);
        Office::create(['name' => 'Kantor A', 'latitude' => -6.3, 'longitude' => 106.8, 'radius_m' => 100])
            ->ips()->create(['cidr' => '192.0.2.0/24', 'label' => 'A']);
        $wifi = 'Sambungkan ke Wi-Fi kantor untuk presensi WFO.';
        $this->postJson('/presensi', $this->payload())->assertUnprocessable()->assertJsonPath('message', $wifi);
        $this->postJson('/presensi', $this->payload(['accuracy' => 151]))
            ->assertUnprocessable()->assertJsonValidationErrors('accuracy');
        $this->assertDatabaseCount('attendances', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $office->forceFill(['wifi_outage_until' => now()->endOfDay()])->save();
        $this->postJson('/presensi', $this->payload(['accuracy' => 151]))
            ->assertUnprocessable()->assertJsonValidationErrors('accuracy');
        $payload = $this->payload();
        $payload['samples'] = [$payload['samples'][0]];
        $this->postJson('/presensi', $payload)->assertUnprocessable()
            ->assertJsonPath('message', 'Lokasi tidak dapat diverifikasi, hubungi admin');
        $this->assertDatabaseCount('attendances', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $payload = $this->payload();
        $this->postJson('/presensi', $payload)->assertOk()->assertJsonPath('attendance.in_wifi_outage', true)
            ->assertJsonPath('attendance.in_note', 'IP luar, mode gangguan Wi-Fi');
        $this->travel(1)->day();
        $this->postJson('/presensi', $payload)->assertUnprocessable()->assertJsonPath('message', $wifi);
        $office->ips()->create(['cidr' => '192.0.2.0/24', 'label' => 'B']);
        $this->postJson('/presensi', $payload)->assertOk()->assertJsonPath('attendance.in_mode', 'WFO')
            ->assertJsonPath('attendance.in_wifi_outage', false);
    }

    public function test_location_v2_wfh_requires_an_active_location_of_the_employee(): void
    {
        Storage::fake('local');
        $employee = $this->employee();
        $this->actingAs($employee);
        $this->travelTo(now()->setTime(8, 0));
        $outside = 'Anda berada di luar radius kantor dan lokasi WFH yang terdaftar.';
        $coordinates = ['name' => 'Rumah', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100, 'valid_from' => today()];
        $this->postJson('/presensi', $this->payload())->assertUnprocessable()->assertJsonPath('message', $outside);
        $this->employee()->wfhLocations()->create($coordinates);
        $location = $employee->wfhLocations()->create($coordinates + ['is_active' => false]);
        $this->postJson('/presensi', $this->payload())->assertUnprocessable()->assertJsonPath('message', $outside);
        $location->update(['is_active' => true]);
        app(SettingService::class)->update(['wfh_allowed' => false]);
        $this->postJson('/presensi', $this->payload())->assertUnprocessable()->assertJsonPath('message', $outside);
        $this->assertDatabaseCount('attendances', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        app(SettingService::class)->update(['wfh_allowed' => true]);
        $office = Office::create(['name' => 'Kantor', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100]);
        $this->postJson('/presensi', $this->payload())->assertOk()->assertJsonPath('attendance.in_mode', 'WFH')
            ->assertJsonPath('attendance.in_wfh_location_id', $location->id);
        $this->assertSame([], Attendance::sole()->in_risk_flags);
        $this->postJson('/presensi', $this->payload())->assertConflict();
        $office->ips()->create(['cidr' => '127.0.0.1/32', 'label' => 'Kantor']);
        $this->postJson('/presensi', $this->payload([
            'confirm_overwrite' => true, 'confirm_target' => now()->toDateString().':in',
        ]))->assertOk()->assertJsonPath('attendance.in_mode', 'WFO')
            ->assertJsonPath('attendance.in_wfh_location_id', null);
    }

    public function test_phase7b_office_deactivated_before_attendance_lock_is_not_used(): void
    {
        Storage::fake('local');
        $employee = $this->employee();
        $this->registerWfh($employee);
        $office = Office::create(['name' => 'Kantor', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100]);
        User::retrieved(function (User $record) use ($employee, $office) {
            if ($record->is($employee)) {
                Office::whereKey($office->id)->update(['is_active' => false]);
            }
        });
        $this->travelTo(now()->setTime(8, 0));
        $this->actingAs($employee)->postJson('/presensi', $this->payload())
            ->assertOk()->assertJsonPath('attendance.in_mode', 'WFH')->assertJsonPath('attendance.in_office_id', null);
    }

    public function test_phase7b_confirmation_cannot_overwrite_a_different_side_at_cutoff(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(12, 0));
        $employee = $this->employee();
        $this->registerWfh($employee);
        $this->actingAs($employee);
        $this->postJson('/presensi', $this->payload())->assertOk()->assertJsonPath('side', 'out');
        $outPhoto = Attendance::sole()->out_photo_path;
        $this->travelTo(now()->setTime(11, 59, 59));
        $this->postJson('/presensi', $this->payload())->assertOk()->assertJsonPath('side', 'in');
        $conflict = $this->postJson('/presensi', $this->payload())->assertConflict();

        $this->travel(1)->second();
        $this->postJson('/presensi', $this->payload([
            'confirm_overwrite' => true,
            'confirm_target' => substr($conflict->json('pending.at'), 0, 10).':'.$conflict->json('side'),
        ]))->assertUnprocessable()->assertJsonValidationErrors('confirm_target');
        $this->assertSame($outPhoto, Attendance::sole()->out_photo_path);
        Storage::disk('local')->assertExists($outPhoto);
    }

    public function test_phase7b_jakarta_midnight_starts_a_new_attendance_day(): void
    {
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2026-12-10 16:59:59 UTC'));
        $employee = $this->employee();
        $this->registerWfh($employee);
        $this->actingAs($employee);
        $this->postJson('/presensi', $this->payload())->assertOk()->assertJsonPath('side', 'out')
            ->assertJsonPath('attendance.date', '2026-12-10');
        $this->travel(1)->second();
        $this->getJson('/presensi/status')->assertOk()->assertJsonPath('attendance', null);
        $this->postJson('/presensi', $this->payload())->assertOk()->assertJsonPath('side', 'in')
            ->assertJsonPath('attendance.date', '2026-12-11');
        $this->assertDatabaseCount('attendances', 2);
    }

    public function test_A02_admin_cannot_open_or_submit_attendance(): void
    {
        Storage::fake('local');
        $admin = $this->employee();
        $admin->update([
            'role' => 'admin',
            'reference_photo_path' => UploadedFile::fake()->image('wajah.jpg')->store('reference-photos', 'local'),
        ]);

        $this->actingAs($admin);
        foreach ([false, true] as $mustChangePassword) {
            $admin->update(['must_change_password' => $mustChangePassword]);
            $this->get('/presensi')->assertForbidden();
            $this->postJson('/presensi', $this->payload())->assertForbidden();
        }
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_attendance_page_requires_a_reference_descriptor_to_start(): void
    {
        Storage::fake('local');
        $employee = $this->employee();
        $employee->update([
            'face_descriptor' => null,
            'reference_photo_path' => UploadedFile::fake()->image('wajah.jpg')->store('reference-photos', 'local'),
        ]);

        $this->actingAs($employee)->get('/presensi')->assertOk()
            ->assertSeeText('Wajah referensi belum didaftarkan. Hubungi admin.')
            ->assertDontSee('id="attendance"', false);

        $employee->update(['face_descriptor' => array_fill(0, 128, 0)]);

        $this->get('/presensi')->assertOk()
            ->assertSee('id="attendance"', false)
            ->assertDontSeeText('Wajah referensi belum didaftarkan. Hubungi admin.');
    }

    public function test_haversine_and_cidr_handle_known_distances_and_both_address_families(): void
    {
        $geo = app(GeoService::class);
        $this->assertSame(0, $geo->distance(-6.2, 106.8, -6.2, 106.8));
        $this->assertSame(111195, $geo->distance(0, 0, 0, 1));
        $this->assertSame(22239, $geo->distance(0, 179.9, 0, -179.9));

        $ips = app(IpMatcher::class);
        $ranges = ['192.0.2.0/24', '198.51.100.22/32', '2001:db8:4::/48', '2001:db8:5::4/128'];
        foreach (['192.0.2.255', '198.51.100.22', '2001:db8:4::a', '2001:db8:5::4'] as $ip) {
            $this->assertTrue($ips->matches($ip, $ranges));
        }
        foreach (['192.0.3.0', '198.51.100.23', '2001:db8:5::5'] as $ip) {
            $this->assertFalse($ips->matches($ip, $ranges));
        }
        $this->assertFalse($ips->isCidr('192.0.2.0/33'));
        $this->assertFalse($ips->isCidr('2001:db8::/129'));
        $this->assertTrue($ips->matches('2001:db8::b', ['::/0']));
    }

    public function test_arrival_departure_and_confirmed_overwrites_recalculate_and_replace_snapshots(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(8, 30));
        $employee = $this->employee();
        $office = Office::create(['name' => 'Kantor pusat', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100]);
        $home = $this->registerWfh($employee, -6.3);
        $office->ips()->create(['cidr' => '203.0.113.0/24', 'label' => 'Jaringan']);
        Office::create(['name' => 'Kantor jauh', 'latitude' => -6.55, 'longitude' => 106.8, 'radius_m' => 100000]);
        Office::create(['name' => 'Kantor tutup', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 500, 'is_active' => false]);
        $this->actingAs($employee)->withServerVariables(['REMOTE_ADDR' => '192.0.2.4'])->withHeader('X-Forwarded-For', '203.0.113.9');

        $office->update(['wifi_outage_until' => now()->endOfDay()]);
        $this->postJson('/presensi', $this->payload())->assertOk()->assertJsonPath('side', 'in')
            ->assertJsonPath('attendance.in_mode', 'WFO')->assertJsonPath('attendance.in_office_id', $office->id)
            ->assertJsonPath('attendance.late_minutes', 15)
            ->assertJsonPath('attendance.in_note', 'IP luar, mode gangguan Wi-Fi');
        $attendance = Attendance::sole();
        $first = $attendance->in_photo_path;
        $this->assertSame('192.0.2.4', $attendance->in_ip);
        Storage::disk('local')->assertExists($first);

        $this->travel(10)->minutes();
        $this->postJson('/presensi', $this->payload())->assertConflict()
            ->assertJsonPath('existing.at', '2026-12-10 08:30:00')
            ->assertJsonPath('existing.office', 'Kantor pusat')
            ->assertJsonPath('pending.at', '2026-12-10 08:40:00')
            ->assertJsonPath('pending.ip_is_office', false)
            ->assertJsonPath('pending.distance_m', 0);
        $this->assertSame([$first], Storage::disk('local')->allFiles());
        $this->postJson('/presensi', $this->payload(['confirm_overwrite' => true, 'confirm_target' => '2026-12-10:in']))->assertOk()
            ->assertJsonPath('attendance.late_minutes', 25);
        Storage::disk('local')->assertMissing($first);

        $this->travelTo(now()->setTime(12, 0));
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
        $this->postJson('/presensi', $this->payload(['latitude' => -6.3]))->assertOk()
            ->assertJsonPath('side', 'out')->assertJsonPath('attendance.out_mode', 'WFH')
            ->assertJsonPath('attendance.out_office_id', $office->id)
            ->assertJsonPath('attendance.out_wfh_location_id', $home->id)
            ->assertJsonPath('attendance.early_leave_minutes', 300);

        $this->travelTo(now()->setTime(17, 1));
        $this->postJson('/presensi', $this->payload(['confirm_overwrite' => true, 'confirm_target' => '2026-12-10:out']))->assertOk()
            ->assertJsonPath('attendance.early_leave_minutes', 0);
        $this->assertSame('08:21:00', Attendance::sole()->workDuration());
        $this->get('/presensi/status')->assertOk()->assertJsonCount(2, 'offices')
            ->assertJsonPath('attendance.id', $attendance->id)
            ->assertJsonMissingPath('attendance.in_photo_path')->assertDontSee('203.0.113.0/24');
        $this->get(route('presensi.snapshot', [$attendance, 'in']))->assertForbidden();
        $this->get(route('presensi.snapshot', [9999, 'in']))->assertForbidden();

        $this->flushSession();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]))
            ->get(route('presensi.snapshot', [$attendance, 'in']))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_office_gps_accuracy_limit_requires_matching_ip_and_radius(): void
    {
        Storage::fake('local');
        $this->travelTo(now('Asia/Jakarta')->setTime(8, 0));
        $employee = $this->employee();
        $this->registerWfh($employee, -6.21);
        Office::create(['name' => 'Kantor', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100])
            ->ips()->create(['cidr' => '192.0.2.0/24', 'label' => 'Kantor']);
        $this->actingAs($employee)->withServerVariables(['REMOTE_ADDR' => '192.0.2.4']);

        $this->postJson('/presensi', $this->payload(['accuracy' => 151, 'latitude' => -6.21]))
            ->assertUnprocessable()->assertJsonValidationErrors('accuracy');
        $this->postJson('/presensi', $this->payload(['accuracy' => 501]))
            ->assertUnprocessable()->assertJsonPath('errors.accuracy.0', 'Akurasi GPS terlalu rendah.');
        $this->assertDatabaseCount('attendances', 0);

        $this->postJson('/presensi', $this->payload(['accuracy' => 292]))
            ->assertOk()->assertJsonPath('attendance.in_mode', 'WFO');
        $this->travelTo(now('Asia/Jakarta')->setTime(16, 0));
        $this->postJson('/presensi', $this->payload(['accuracy' => 500]))
            ->assertOk()->assertJsonPath('attendance.out_mode', 'WFO');

        $this->assertDatabaseHas('attendances', ['user_id' => $employee->id, 'in_accuracy_m' => 292, 'out_accuracy_m' => 500]);
    }

    public function test_office_gps_accuracy_limit_cannot_be_stricter_than_the_general_limit(): void
    {
        Storage::fake('local');
        $this->travelTo(now('Asia/Jakarta')->setTime(8, 0));
        app(SettingService::class)->update(['max_gps_accuracy_office_m' => 100]);
        Office::create(['name' => 'Kantor', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100])
            ->ips()->create(['cidr' => '192.0.2.0/24', 'label' => 'Kantor']);

        $this->actingAs($this->employee())->withServerVariables(['REMOTE_ADDR' => '192.0.2.4'])
            ->postJson('/presensi', $this->payload(['accuracy' => 150]))
            ->assertOk()->assertJsonPath('attendance.in_mode', 'WFO');
    }

    public function test_rejects_bad_accuracy_wrong_face_missing_reference_and_wfh_disabled(): void
    {
        Storage::fake('local');
        $employee = $this->employee();
        $this->registerWfh($employee);
        $this->actingAs($employee);
        $this->postJson('/presensi', $this->payload(['accuracy' => 151]))
            ->assertUnprocessable()->assertJsonValidationErrors('accuracy');
        $this->postJson('/presensi', $this->payload(['face_descriptor' => array_fill(0, 128, 0.1)]))
            ->assertUnprocessable()->assertJsonValidationErrors('face_descriptor');
        $this->postJson('/presensi', $this->payload(['snapshot' => base64_encode('bukan JPEG')]))
            ->assertUnprocessable()->assertJsonValidationErrors('snapshot');
        $employee->update(['face_descriptor' => null]);
        $this->postJson('/presensi', $this->payload())
            ->assertUnprocessable()->assertJsonValidationErrors('face_descriptor');
        $employee->update(['face_descriptor' => array_fill(0, 128, 0)]);
        app(SettingService::class)->update(['wfh_allowed' => false]);
        $this->postJson('/presensi', $this->payload())
            ->assertUnprocessable()->assertJsonValidationErrors('latitude');
        $this->assertDatabaseCount('attendances', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_removed_form_endpoint_returns_not_found(): void
    {
        $this->actingAs($this->employee())->post('/presensi/form')->assertNotFound();
    }

    public function test_attendance_requires_location_samples(): void
    {
        $this->actingAs($this->employee());
        $payload = $this->payload();
        unset($payload['samples']);
        $this->postJson('/presensi', $payload)->assertUnprocessable()->assertJsonValidationErrors('samples');
    }

    public function test_attendance_requires_client_timezone(): void
    {
        $this->actingAs($this->employee());
        $payload = $this->payload();
        unset($payload['client_timezone']);
        $this->postJson('/presensi', $payload)->assertUnprocessable()->assertJsonValidationErrors('client_timezone');
    }

    public function test_forwarded_ip_is_used_only_for_an_explicitly_trusted_proxy(): void
    {
        Storage::fake('local');
        config(['trustedproxy.proxies' => ['192.0.2.4']]);
        $employee = $this->employee();
        $this->registerWfh($employee);
        $this->actingAs($employee)->withServerVariables(['REMOTE_ADDR' => '192.0.2.4']);
        $this->withHeader('X-Forwarded-For', '2001:db8::7')->post('/presensi', $this->payload())
            ->assertOk()->assertJsonStructure(['attendance']);
        $attendance = Attendance::sole();
        $this->assertSame('2001:db8::7', $attendance->in_ip ?? $attendance->out_ip);
    }

    private function employee(): User
    {
        return User::factory()->create([
            'must_change_password' => false,
            'face_descriptor' => array_fill(0, 128, 0),
        ]);
    }

    private function registerWfh(User $employee, float $latitude = -6.2): \App\Models\WfhLocation
    {
        return $employee->wfhLocations()->create(['name' => 'Rumah', 'latitude' => $latitude, 'longitude' => 106.8, 'valid_from' => today()]);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'latitude' => -6.2,
            'longitude' => 106.8,
            'client_timezone' => 'Asia/Jakarta',
            'samples' => array_map(fn ($ts) => [
                'lat' => ($overrides['latitude'] ?? -6.2) + ($ts === 4000 ? 0.00001 : 0),
                'lng' => $overrides['longitude'] ?? 106.8,
                'accuracy' => $overrides['accuracy'] ?? 20,
                'ts' => $ts,
            ], [1000, 4000, 9000]),
            'face_descriptor' => array_fill(0, 128, 0),
            'snapshot' => 'data:image/jpeg;base64,'.base64_encode(UploadedFile::fake()->image('foto.jpg')->getContent()),
        ], $overrides);
    }
}
