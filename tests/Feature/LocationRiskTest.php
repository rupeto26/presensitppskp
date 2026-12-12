<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Office;
use App\Models\User;
use App\Services\LocationRiskService;
use App\Services\SettingService;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class LocationRiskTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(8, 0));
        Storage::fake('local');
        $this->employee = User::factory()->create([
            'name' => 'Pegawai Risiko',
            'must_change_password' => false,
            'face_descriptor' => array_fill(0, 128, 0),
        ]);
        $this->employee->wfhLocations()->create(['name' => 'Rumah', 'latitude' => -6.2, 'longitude' => 106.8, 'valid_from' => today()]);
    }

    public function test_R_IP_MISMATCH_requires_office_coordinates_and_no_active_office_ip(): void
    {
        $office = Office::create(['name' => 'Kantor', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100, 'is_active' => true]);
        $office->ips()->create(['cidr' => '192.0.2.0/24', 'label' => 'Kantor']);
        $office->update(['wifi_outage_until' => now()->endOfDay()]);
        $inactive = Office::create(['name' => 'Kantor lama', 'latitude' => -6.5, 'longitude' => 106.8, 'radius_m' => 100, 'is_active' => false]);
        $inactive->ips()->create(['cidr' => '203.0.113.0/24', 'label' => 'Kantor lama']);
        $this->actingAs($this->employee)->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
        $this->postJson('/presensi', $this->payload())->assertOk();
        $this->assertSame(['IP_MISMATCH'], Attendance::sole()->in_risk_flags);
        $this->assertSame(40, Attendance::sole()->in_risk_score);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.9']);
        $this->postJson('/presensi', $this->payload() + ['confirm_overwrite' => true, 'confirm_target' => today()->toDateString().':in'])->assertOk();
        $this->assertSame([], Attendance::sole()->in_risk_flags);
        $this->assertRisk([], 0, atOffice: false, officeIp: false);
        $this->assertRisk([], 0, atOffice: false, officeIp: true);
    }

    public function test_R_STATIC_SAMPLES_compares_both_coordinates_at_six_decimals(): void
    {
        $samples = $this->samples([-6.2, -6.2000001, -6.2]);
        $samples[2]['lng'] = 106.8000001;
        $this->assertRisk(['STATIC_SAMPLES'], 30, ['samples' => $samples]);
        $this->assertRisk([LocationRiskService::FEW_SAMPLES], 15, ['samples' => array_slice($samples, 0, 2)]);
        $samples[2]['lng'] = 106.800001;
        $this->assertRisk([], 0, ['samples' => $samples]);
        $samples[2]['lng'] = 106.8;
        $samples[2]['lat'] = -6.200001;
        $this->assertRisk([], 0, ['samples' => $samples]);
    }

    public function test_R_FEW_SAMPLES_accepts_one_sample_and_office_ip_exempts_sample_and_repeat_signals(): void
    {
        $office = Office::create(['name' => 'Kantor', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100, 'is_active' => true]);
        $office->ips()->create(['cidr' => '192.0.2.0/24', 'label' => 'Kantor']);
        $office->update(['wifi_outage_until' => now()->endOfDay()]);
        app(SettingService::class)->update(['risk_reject_threshold' => 0]);
        $this->previous(now()->subDays(2));
        $identical = $this->samples([-6.2, -6.2, -6.2]);
        $single = $this->payload(['samples' => [$identical[0]]]);
        $today = fn () => $this->employee->attendances()->where('date', now()->toDateString())->sole();

        $this->actingAs($this->employee)->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
        $this->postJson('/presensi', $single)->assertOk();
        $this->assertSame(85, $today()->in_risk_score);
        $this->assertSame(['IP_MISMATCH', 'REPEAT_COORD', LocationRiskService::FEW_SAMPLES], $today()->in_risk_flags);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.9']);
        foreach ([[$identical[0]], $identical] as $samples) {
            $this->postJson('/presensi', $this->payload(['samples' => $samples, 'confirm_overwrite' => true,
                'confirm_target' => today()->toDateString().':in']))->assertOk();
            $this->assertSame(0, $today()->in_risk_score);
            $this->assertSame([], $today()->in_risk_flags);
        }
        $this->assertRisk(['ROUND_ACCURACY'], 15, ['samples' => $this->samples(accuracies: [1, 3, 5])], officeIp: true);
    }

    public function test_R_REPEAT_COORD_checks_both_sides_of_the_same_users_prior_30_days(): void
    {
        $this->previous(now()->subDays(31));
        $this->previous(now()->subHour());
        $other = User::factory()->create();
        $other->attendances()->create([
            'date' => now()->subDays(2)->toDateString(), 'in_at' => now()->subDays(2),
            'in_latitude' => -6.2, 'in_longitude' => 106.8,
        ]);
        $this->assertRisk([], 0);

        $this->previous(now()->subDays(30), side: 'out');
        $this->assertRisk(['REPEAT_COORD'], 30, ['latitude' => -6.20000001]);
        $this->assertRisk([], 0, ['latitude' => -6.2000001]);
        $this->assertRisk([], 0, ['longitude' => 106.8000001]);
    }

    public function test_R_ROUND_ACCURACY_requires_every_accuracy_to_be_a_whole_number_at_most_five(): void
    {
        $this->assertRisk(['ROUND_ACCURACY'], 15, ['samples' => $this->samples(accuracies: [1, 3, 5])]);
        $this->assertRisk([], 0, ['samples' => $this->samples(accuracies: [1, 3, 5.1])]);
        $this->assertRisk([], 0, ['samples' => $this->samples(accuracies: [1, 2.5, 3])]);
        $this->assertRisk([], 0, ['samples' => $this->samples(accuracies: [1, 3, 6])]);
    }

    public function test_R_IMPOSSIBLE_TRAVEL_uses_latest_event_within_24_hours_and_both_limits(): void
    {
        $prior = $this->previous(now()->subHours(24)->subSecond(), -45.0, 'out');
        $this->assertRisk([], 0);

        $prior->update(['out_at' => now()->subDay()]);
        $this->assertRisk(['IMPOSSIBLE_TRAVEL'], 25);
        $prior->update(['out_at' => now()->subDay()->setTime(17, 0), 'out_latitude' => -7.0]);
        $this->assertRisk([], 0);
        $today = $this->previous(now()->subMinutes(3), -6.3);
        $today->update(['out_at' => now()->subSecond(), 'out_latitude' => -6.19, 'out_longitude' => 106.8]);
        $this->assertRisk([], 0);

        $today->update(['out_latitude' => -6.21799]);
        $this->assertRisk(['IMPOSSIBLE_TRAVEL'], 25);

        $today->update(['out_at' => now()->subMinute(), 'out_latitude' => -6.222482]);
        $this->assertRisk([], 0);
        $today->update(['out_latitude' => -6.222484]);
        $this->assertRisk(['IMPOSSIBLE_TRAVEL'], 25);
    }

    public function test_R_TIMEZONE_MISMATCH_allows_each_indonesian_timezone(): void
    {
        foreach (['Asia/Jakarta', 'Asia/Pontianak', 'Asia/Makassar', 'Asia/Jayapura'] as $timezone) {
            $this->assertRisk([], 0, ['client_timezone' => $timezone]);
        }
        $this->assertRisk(['TIMEZONE_MISMATCH'], 10, ['client_timezone' => 'Asia/Bangkok']);
    }

    public function test_R_SCORE_ACCUMULATION_caps_total_without_dropping_flags_and_persists_each_side(): void
    {
        $this->previous(now()->subDays(2));
        $this->previous(now()->subMinute(), -6.5);
        Office::create(['name' => 'Kantor', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100,
            'is_active' => true, 'wifi_outage_until' => now()->endOfDay()]);
        app(SettingService::class)->update(['risk_reject_threshold' => 0]);
        $this->actingAs($this->employee);
        $this->postJson('/presensi', $this->payload([
            'samples' => $this->samples([-6.2, -6.2, -6.2], [1, 3, 5]),
            'client_timezone' => 'UTC',
            'confirm_overwrite' => true,
            'confirm_target' => today()->toDateString().':in',
        ]))->assertOk();

        $attendance = $this->employee->attendances()->where('date', now()->toDateString())->sole();
        $flags = ['IP_MISMATCH', 'STATIC_SAMPLES', 'REPEAT_COORD', 'ROUND_ACCURACY', 'IMPOSSIBLE_TRAVEL', 'TIMEZONE_MISMATCH'];
        $this->assertSame(100, $attendance->in_risk_score);
        $this->assertSame($flags, $attendance->in_risk_flags);
        $this->assertNull($attendance->out_risk_score);

        $this->travelTo(now()->setTime(17, 0));
        $this->postJson('/presensi', $this->payload(['samples' => $this->samples(accuracies: [8, 9, 10])]))->assertOk();
        $attendance->refresh();
        $this->assertSame(70, $attendance->out_risk_score);
        $this->assertSame(['IP_MISMATCH', 'REPEAT_COORD'], $attendance->out_risk_flags);
        $this->assertSame($flags, $attendance->in_risk_flags);
    }

    public function test_R_REJECT_THRESHOLD_returns_a_generic_error_and_preserves_attendance_and_photo(): void
    {
        app(SettingService::class)->update(['risk_flag_threshold' => 30, 'risk_reject_threshold' => 30]);
        $this->actingAs($this->employee);
        $data = $this->payload(['samples' => $this->samples([-6.2, -6.2, -6.2])]);
        $message = 'Lokasi tidak dapat diverifikasi, hubungi admin';
        $this->postJson('/presensi', $data)->assertUnprocessable()->assertExactJson([
            'message' => $message, 'errors' => ['latitude' => [$message]],
        ]);
        $this->assertDatabaseCount('attendances', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->postJson('/presensi', $this->payload())->assertOk();
        $original = Attendance::sole();
        $this->travel(1)->minutes();
        $this->postJson('/presensi', $data + ['confirm_overwrite' => true, 'confirm_target' => today()->toDateString().':in'])
            ->assertUnprocessable()->assertJsonValidationErrors('latitude');
        $this->assertSame($original->getAttributes(), $original->fresh()->getAttributes());
        $this->assertSame([$original->in_photo_path], Storage::disk('local')->allFiles());
    }

    public function test_R_SETTINGS_validate_ranges_and_combined_updates_and_reset_atomically(): void
    {
        $this->actingAs($this->admin());
        $settings = app(SettingService::class);
        $this->assertSame('40', $settings->all()['risk_flag_threshold']);
        $this->assertSame('55', $settings->all()['risk_reject_threshold']);

        foreach (['risk_flag_threshold', 'risk_reject_threshold'] as $key) {
            foreach ([-1, 101, 40.5, true, '40.0', 'salah', null] as $invalid) {
                $this->patchJson('/admin/setting', [$key => $invalid, 'wfh_allowed' => 0])
                    ->assertUnprocessable()->assertJsonValidationErrors($key);
            }
        }
        $this->patchJson('/admin/setting', ['risk_reject_threshold' => 39, 'wfh_allowed' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('risk_reject_threshold');
        $this->assertDatabaseCount('settings', 0);

        $this->patch('/admin/setting', ['risk_flag_threshold' => '0', 'risk_reject_threshold' => '30'])->assertRedirect('/admin/setting');
        $this->assertSame('0', $settings->all()['risk_flag_threshold']);
        $this->assertSame('30', $settings->all()['risk_reject_threshold']);
        $this->deleteJson('/admin/setting/risk_flag_threshold')->assertUnprocessable()->assertJsonValidationErrors('risk_reject_threshold');
        $this->patchJson('/admin/setting', ['risk_flag_threshold' => 31, 'wfh_allowed' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('risk_reject_threshold');
        $this->assertSame('0', $settings->all()['risk_flag_threshold']);
        $this->assertDatabaseMissing('settings', ['key' => 'wfh_allowed']);

        $this->patch('/admin/setting', ['risk_flag_threshold' => 100, 'risk_reject_threshold' => 100])->assertRedirect('/admin/setting');
        $this->assertSame('100', $settings->all()['risk_flag_threshold']);
        $this->assertSame('100', $settings->all()['risk_reject_threshold']);
        $this->deleteJson('/admin/setting/risk_reject_threshold')->assertUnprocessable()->assertJsonValidationErrors('risk_reject_threshold');
        $this->delete('/admin/setting/risk_flag_threshold')->assertRedirect('/admin/setting');
        $this->delete('/admin/setting/risk_reject_threshold')->assertRedirect('/admin/setting');
        $this->assertSame('55', $settings->all()['risk_reject_threshold']);
        $this->assertSame('40', $settings->all()['risk_flag_threshold']);
        $this->assertDatabaseCount('settings', 0);
    }

    public function test_R_EMPLOYEE_PRIVACY_hides_scores_and_flags_on_all_employee_outputs(): void
    {
        $this->actingAs($this->employee);
        $response = $this->postJson('/presensi', $this->payload(['samples' => $this->samples([-6.2, -6.2, -6.2], [1, 3, 5])]))->assertOk();
        $this->assertSame(45, Attendance::sole()->in_risk_score);
        foreach ([$response, $this->getJson('/presensi/status')->assertOk()] as $json) {
            foreach (['in_risk_score', 'out_risk_score', 'in_risk_flags', 'out_risk_flags'] as $field) {
                $json->assertJsonMissingPath('attendance.'.$field);
            }
        }
        $this->previous(now()->subDay())->update(['in_risk_score' => 0, 'in_risk_flags' => []]);

        $this->get('/rekap?risk_only=1')->assertOk()->assertSee('Pegawai Risiko')
            ->assertDontSee('Hanya yang perlu dicek')->assertDontSee('Perlu dicek · skor')->assertDontSee('STATIC_SAMPLES')
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 2);
        foreach (['unduh', 'unduh-lengkap'] as $path) {
            $sheet = $this->sheet('/rekap/'.$path.'?risk_only=1');
            $this->assertCount(3, $sheet);
            $this->assertSame('Pegawai Risiko', $sheet[1][1]);
            $values = array_merge(...$sheet);
            $this->assertNotContains('Skor risiko Masuk', $values);
            $this->assertNotContains('Kode sinyal Masuk', $values);
            $this->assertStringNotContainsString('Lokasi perlu dicek', implode(' ', $values));
            $this->assertStringNotContainsString('STATIC_SAMPLES', implode(' ', $values));
            $this->assertNotContains(45, $values);
        }
    }

    public function test_R_ADMIN_REPORT_flags_both_sides_and_filters_html_and_exports(): void
    {
        $flagged = $this->previous(now(), side: 'out');
        $flagged->update(['out_risk_score' => 40, 'out_risk_flags' => ['IP_MISMATCH'], 'out_mode' => 'WFO']);
        $other = User::factory()->create(['name' => 'Pegawai Aman']);
        $other->attendances()->create(['date' => now()->toDateString(), 'in_at' => now(), 'in_risk_score' => 39]);
        $this->actingAs($this->admin());

        $this->get('/rekap')->assertOk()->assertSee('Pegawai Aman')->assertSee('Perlu dicek · skor 40 (keluar)')
            ->assertDontSee('Perlu dicek · skor 39');
        $this->get('/rekap?risk_only=1')->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 1 && $rows->first()->user_id === $this->employee->id);
        $basic = $this->sheet('/rekap/unduh?risk_only=1');
        $this->assertCount(2, $basic);
        $this->assertStringContainsString('Lokasi perlu dicek (skor 40)', end($basic[1]));
        $this->assertNotContains('Kode sinyal Keluar', $basic[0]);

        $flagged->update(['in_at' => now()->subHour(), 'in_risk_score' => 45, 'in_risk_flags' => ['REPEAT_COORD', LocationRiskService::FEW_SAMPLES]]);
        $this->get('/rekap?risk_only=1')->assertOk()->assertSeeText(['Perlu dicek · skor 45 (masuk)', 'Perlu dicek · skor 40 (keluar)']);
        [$headings, $row] = $this->sheet('/rekap/unduh-lengkap?risk_only=1');
        $data = array_combine($headings, $row);
        $this->assertSame(45, $data['Skor risiko Masuk']);
        $this->assertSame('REPEAT_COORD, FEW_SAMPLES', $data['Kode sinyal Masuk']);
        $this->assertSame(40, $data['Skor risiko Keluar']);
        $this->assertSame('IP_MISMATCH', $data['Kode sinyal Keluar']);
        $this->assertStringContainsString('Lokasi perlu dicek (skor 45) saat masuk', $data['Keterangan']);
    }

    public function test_R_SAMPLE_VALIDATION_rejects_invalid_input_and_uses_the_best_sample(): void
    {
        $this->actingAs($this->employee);
        $samples = $this->samples();
        foreach ([
            [[], 'samples'],
            [array_fill(0, 11, $samples[0]), 'samples'],
            [[2 => $samples[0], 3 => $samples[1], 4 => $samples[2]], 'samples'],
            [[...$samples, array_replace($samples[2], ['ts' => $samples[2]['ts']])], 'samples'],
            [[...$samples, array_replace($samples[2], ['ts' => $samples[0]['ts'] + 30_001])], 'samples'],
            [[array_replace($samples[0], ['lat' => 91]), $samples[1], $samples[2]], 'samples.0.lat'],
            [[array_replace($samples[0], ['lng' => -181]), $samples[1], $samples[2]], 'samples.0.lng'],
            [[array_replace($samples[0], ['accuracy' => -1]), $samples[1], $samples[2]], 'samples.0.accuracy'],
            [[array_replace($samples[0], ['accuracy' => '1e999']), $samples[1], $samples[2]], 'samples.0.accuracy'],
            [[array_replace($samples[0], ['ts' => 'salah']), $samples[1], $samples[2]], 'samples.0.ts'],
        ] as [$invalid, $error]) {
            $this->postJson('/presensi', $this->payload(['samples' => $invalid]))->assertUnprocessable()->assertJsonValidationErrors($error);
        }
        $this->postJson('/presensi', $this->payload(['client_timezone' => null]))->assertUnprocessable()->assertJsonValidationErrors('client_timezone');
        $this->assertDatabaseCount('attendances', 0);

        $samples[2]['ts'] = $samples[0]['ts'] + 30_000;
        $this->postJson('/presensi', $this->payload(['samples' => $samples, 'latitude' => 70, 'accuracy' => 999]))->assertOk();
        $attendance = Attendance::sole();
        $this->assertSame(-6.20002, (float) $attendance->in_latitude);
        $this->assertSame(106.8, (float) $attendance->in_longitude);
        $this->assertSame(8.0, (float) $attendance->in_accuracy_m);
    }

    public function test_json_confirmation_preserves_location_signals(): void
    {
        $this->actingAs($this->employee);
        $data = $this->payload(['samples' => $this->samples([-6.2, -6.2, -6.2])]);
        $this->postJson('/presensi', $data)->assertOk();
        $this->postJson('/presensi', $data)->assertConflict();
        $this->postJson('/presensi', $data + ['confirm_overwrite' => true, 'confirm_target' => today()->toDateString().':in'])->assertOk();
        $this->assertSame(['STATIC_SAMPLES'], Attendance::sole()->in_risk_flags);
    }

    private function assertRisk(array $flags, int $score, array $location = [], bool $atOffice = false, bool $officeIp = false): void
    {
        $risk = app(LocationRiskService::class)->assess(
            $this->employee, $location + ['latitude' => -6.2, 'longitude' => 106.8, 'samples' => $this->samples()], $atOffice, $officeIp, now(),
        );

        $this->assertSame(['score' => $score, 'flags' => $flags], $risk);
    }

    private function previous(CarbonInterface $at, float $latitude = -6.2, string $side = 'in'): Attendance
    {
        return $this->employee->attendances()->create([
            'date' => $at->toDateString(), $side.'_at' => $at,
            $side.'_latitude' => $latitude, $side.'_longitude' => 106.8,
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
    }

    private function samples(array $latitudes = [-6.2, -6.20001, -6.20002], array $accuracies = [10, 9, 8]): array
    {
        return array_map(fn ($lat, $accuracy, $index) => [
            'lat' => $lat, 'lng' => 106.8, 'accuracy' => $accuracy, 'ts' => now()->timestamp * 1000 + $index * 4000,
        ], $latitudes, $accuracies, [0, 1, 2]);
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'samples' => $this->samples(), 'client_timezone' => 'Asia/Jakarta',
            'face_descriptor' => array_fill(0, 128, 0),
            'snapshot' => base64_encode(UploadedFile::fake()->image('foto.jpg')->getContent()),
        ];
    }

    private function sheet(string $path): array
    {
        $response = $this->get($path)->assertOk();
        $file = tempnam(sys_get_temp_dir(), 'presensi-');
        try {
            file_put_contents($file, $response->streamedContent());

            return IOFactory::load($file)->getActiveSheet()->toArray(formatData: false);
        } finally {
            unlink($file);
        }
    }
}
