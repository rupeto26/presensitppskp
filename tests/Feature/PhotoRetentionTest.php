<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Setting;
use App\Models\User;
use App\Services\SettingService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotoRetentionTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2027-01-01 01:00:00', 'Asia/Jakarta'));
        Storage::fake('local');
        $this->employee = User::factory()->create(['must_change_password' => false]);
    }

    public function test_r01_validates_and_saves_retention_atomically_with_other_settings(): void
    {
        $settings = app(SettingService::class);
        $settings->seedDefaults();
        $this->assertDatabaseHas('settings', ['key' => 'photo_retention_months', 'value' => '1']);

        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        $this->get(route('admin.settings.index'))->assertOk()
            ->assertSeeText('Simpan foto presensi (bulan)')
            ->assertSeeText('Foto presensi lebih lama dari batas ini dihapus otomatis tiap tanggal 1. Unduh rekap dulu jika perlu arsip.');

        $before = $settings->all();
        foreach ([0, 25, 'abc', 1.5, '1.0', true] as $invalid) {
            $this->patchJson('/admin/setting', ['photo_retention_months' => $invalid, 'jam_masuk' => '07:30'])
                ->assertUnprocessable()->assertJsonValidationErrors('photo_retention_months');
            $this->assertEquals($before, Setting::pluck('value', 'key')->all());
            $this->assertSame($before, $settings->all());
        }

        foreach (['24' => '07:30', '1' => '07:45'] as $months => $start) {
            $this->patch('/admin/setting', ['photo_retention_months' => (string) $months, 'jam_masuk' => $start])
                ->assertRedirect(route('admin.settings.index'))->assertSessionHasNoErrors();
            $this->assertDatabaseHas('settings', ['key' => 'photo_retention_months', 'value' => (string) $months]);
            $this->assertDatabaseHas('settings', ['key' => 'jam_masuk', 'value' => $start]);
            $this->assertSame((string) $months, $settings->all()['photo_retention_months']);
            $this->assertSame($start, $settings->all()['jam_masuk']);
        }

        $this->patchJson('/admin/setting', ['photo_retention_months' => 24, 'jam_masuk' => '12:00'])
            ->assertUnprocessable()->assertJsonValidationErrors('jam_batas_masuk_keluar');
        $this->assertDatabaseHas('settings', ['key' => 'photo_retention_months', 'value' => '1']);
        $this->assertDatabaseHas('settings', ['key' => 'jam_masuk', 'value' => '07:45']);
    }

    public function test_r02_prunes_only_before_the_start_of_the_previous_month_by_default(): void
    {
        Log::spy();
        $expired = $this->attendance('2026-11-30');
        $previous = $this->attendance('2026-12-01');
        $current = $this->attendance('2027-01-01');

        $this->artisan('presensi:prune-photos')->expectsOutput('2 foto dihapus (6 byte).')->assertSuccessful();

        $disk = Storage::disk('local');
        $disk->assertMissing([$expired->in_photo_path, $expired->out_photo_path, 'attendance/2026/11']);
        $this->assertPruned($expired);
        foreach ([$previous, $current] as $kept) {
            $disk->assertExists([$kept->in_photo_path, $kept->out_photo_path]);
            $this->assertSame($kept->getAttributes(), $kept->fresh()->getAttributes());
        }

        Log::shouldHaveReceived('log')->once()->with('info', 'presensi:prune-photos', [
            'photos' => 2, 'bytes' => 6, 'failed' => 0, 'cutoff' => '2026-12-01', 'dry_run' => false,
        ]);
    }

    public function test_r03_dry_run_reports_count_and_size_without_changes(): void
    {
        $attendance = $this->attendance('2026-11-30');

        $this->artisan('presensi:prune-photos', ['--dry-run' => true])
            ->expectsOutput('2 foto akan dihapus (6 byte).')->assertSuccessful();

        Storage::disk('local')->assertExists([$attendance->in_photo_path, $attendance->out_photo_path]);
        $this->assertSame($attendance->getAttributes(), $attendance->fresh()->getAttributes());
    }

    public function test_r04_clears_paths_of_missing_files_and_can_be_run_again(): void
    {
        $attendance = $this->attendance('2026-11-30');
        Storage::disk('local')->delete([$attendance->in_photo_path, $attendance->out_photo_path]);

        $this->artisan('presensi:prune-photos')->expectsOutput('0 foto dihapus (0 byte).')->assertSuccessful();
        $this->assertPruned($attendance);
        Storage::disk('local')->assertMissing('attendance/2026/11');

        $this->travel(1)->hour();
        $this->artisan('presensi:prune-photos')->assertSuccessful();
        $this->assertSame('2027-01-01 01:00:00', $attendance->fresh()->photos_pruned_at->toDateTimeString());
    }

    public function test_r05_preserves_employee_face_reference(): void
    {
        $reference = 'reference-photos/pegawai.jpg';
        Storage::disk('local')->put($reference, 'foto referensi');
        $this->employee->update(['reference_photo_path' => $reference]);
        $this->attendance('2026-11-30');

        $this->artisan('presensi:prune-photos')->assertSuccessful();

        $this->assertSame('foto referensi', Storage::disk('local')->get($reference));
        $this->assertSame($reference, $this->employee->fresh()->reference_photo_path);
    }

    public function test_r06_preserves_attendance_data_besides_photo_fields(): void
    {
        $attendance = $this->attendance('2026-11-30');
        $attendance->update([
            'in_at' => '2026-11-30 08:30:00',
            'out_at' => '2026-11-30 16:30:00',
            'in_latitude' => -6.2380009,
            'out_longitude' => 106.7987969,
            'in_mode' => 'WFH',
            'in_risk_score' => 40,
            'out_risk_flags' => ['outside_network'],
            'in_face_distance' => 0.45,
            'late_minutes' => 15,
        ]);
        $attendance->refresh();
        $photoFields = ['in_photo_path', 'out_photo_path', 'photos_pruned_at'];

        $this->artisan('presensi:prune-photos')->assertSuccessful();

        $this->assertPruned($attendance);
        $this->assertSame(
            Arr::except($attendance->getAttributes(), $photoFields),
            Arr::except($attendance->fresh()->getAttributes(), $photoFields),
        );
    }

    public function test_r07_schedules_pruning_on_the_first_of_each_month_at_one_in_jakarta(): void
    {
        $this->assertSame(0, Artisan::call('schedule:list', ['--json' => true]));
        $tasks = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $task = collect($tasks)->sole(fn ($task) => str_contains($task['command'], 'presensi:prune-photos'));
        $this->assertSame('0 1 1 * *', $task['expression']);
        $this->assertSame('Asia/Jakarta', $task['timezone']);

        $event = collect(app(Schedule::class)->events())->sole(fn ($event) => str_contains($event->command, 'presensi:prune-photos'));
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_r08_only_admin_sees_retention_status_and_expired_photos_return_404(): void
    {
        $attendance = $this->attendance('2026-11-30');
        $report = route('rekap.index', ['start_date' => '2026-11-30', 'end_date' => '2026-11-30']);
        $snapshot = route('presensi.snapshot', [$attendance, 'in']);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        $this->get($report)->assertOk()->assertSeeText('Foto masuk')->assertSee('data-snapshot href="'.$snapshot.'"', false);
        $this->get($snapshot)->assertOk();

        $this->artisan('presensi:prune-photos')->assertSuccessful();

        $this->get($report)->assertOk()->assertSeeText('Foto dihapus (retensi)')->assertDontSee('data-snapshot href=', false);
        $this->get($snapshot)->assertNotFound();
        $this->get(route('presensi.snapshot', [$attendance, 'out']))->assertNotFound();
        $this->actingAs($this->employee)->get($snapshot)->assertForbidden();
        $this->get($report)->assertOk()->assertDontSeeText('Foto dihapus (retensi)');
    }

    private function attendance(string $date): Attendance
    {
        $directory = 'attendance/'.substr(str_replace('-', '/', $date), 0, 7);
        $in = "$directory/in.jpg";
        $out = "$directory/out.jpg";
        Storage::disk('local')->put($in, 'in');
        Storage::disk('local')->put($out, 'out!');

        return $this->employee->attendances()->create(['date' => $date, 'in_photo_path' => $in, 'out_photo_path' => $out])->refresh();
    }

    private function assertPruned(Attendance $attendance): void
    {
        $pruned = $attendance->fresh();
        $this->assertNull($pruned->in_photo_path);
        $this->assertNull($pruned->out_photo_path);
        $this->assertSame('2027-01-01 01:00:00', $pruned->photos_pruned_at?->toDateTimeString());
    }
}
