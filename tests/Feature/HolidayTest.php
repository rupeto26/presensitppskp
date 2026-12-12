<?php

namespace Tests\Feature;

use App\Models\Holiday;
use App\Models\User;
use App\Services\HolidaySyncService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class HolidayTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_installs_the_approved_holiday_dates(): void
    {
        foreach ([
            [2026, 'libur_nasional', '01-01 01-16 02-17 03-19 03-21 03-22 04-03 04-05 05-01 05-14 05-27 05-31 06-01 06-16 08-17 08-25 12-25'],
            [2026, 'cuti_bersama', '02-16 03-18 03-20 03-23 03-24 05-15 05-28 12-24'],
            [2027, 'libur_nasional', '01-01 01-05 02-06 03-08 03-10 03-11 03-26 03-28 05-01 05-06 05-17 05-20 06-01 06-06 08-15 08-17 12-25 12-26'],
            [2027, 'cuti_bersama', '02-05 03-09 03-12 03-15 03-25 05-18 05-19 12-24'],
        ] as [$year, $type, $dates]) {
            $expected = array_map(fn ($date) => "{$year}-{$date}", explode(' ', $dates));
            $this->assertSame($expected, Holiday::whereYear('date', $year)->where('type', $type)
                ->where('source', 'skb')->orderBy('date')->pluck('date')->all());
        }
        $this->assertDatabaseCount('holidays', 51);
    }

    public function test_sync_adds_only_new_dates_from_this_year_onward(): void
    {
        $this->travelTo(Carbon::parse('2025-12-31 17:01:00', 'UTC'));
        $admin = Holiday::create(['date' => '2026-12-01', 'name' => 'Libur admin', 'type' => 'cuti_bersama', 'source' => 'admin']);
        $admin->refresh();
        $skb = Holiday::where('date', '2026-01-01')->sole();
        $event = ['holiday' => true, 'summary' => ['Tanggal baru'], 'description' => []];
        Http::preventStrayRequests();
        Http::fake([HolidaySyncService::URL => Http::response([
            'info' => $event,
            '2025-12-31' => $event,
            '2026-01-01' => $event,
            '2026-12-01' => $event,
            '2026-12-02' => $event,
            '2027-12-02' => array_replace($event, ['description' => ['Hari libur', 'CUTI BERSAMA']]),
            '2028-12-02' => array_replace($event, ['summary' => ['Cuti Bersama tambahan']]),
            '2026-12-03' => array_replace($event, ['holiday' => false]),
            '2026-12-04' => array_replace($event, ['summary' => []]),
            '2026-02-30' => $event,
        ])]);

        $this->artisan('presensi:sync-holidays')->expectsOutput('3 tanggal baru ditambahkan.')->assertSuccessful();
        $this->artisan('presensi:sync-holidays')->expectsOutput('0 tanggal baru ditambahkan.')->assertSuccessful();

        $this->assertSame($skb->getAttributes(), $skb->fresh()->getAttributes());
        $this->assertSame($admin->getAttributes(), $admin->fresh()->getAttributes());
        $this->assertSame([
            ['2026-12-02', 'Tanggal baru', 'libur_nasional'],
            ['2027-12-02', 'Tanggal baru', 'cuti_bersama'],
            ['2028-12-02', 'Cuti Bersama tambahan', 'cuti_bersama'],
        ], Holiday::where('source', 'sync')->orderBy('date')->get()->map(fn ($row) => [$row->date, $row->name, $row->type])->all());
        Http::assertSentCount(2);
    }

    public function test_sync_warns_without_failing_or_changing_data_if_calendar_is_unavailable(): void
    {
        Log::spy();
        $before = Holiday::orderBy('date')->get()->toArray();

        Http::fakeSequence(HolidaySyncService::URL)
            ->pushFailedConnection()->push('{"2026-12-30":')->push([])->push('', 503);
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->artisan('presensi:sync-holidays')->expectsOutput(HolidaySyncService::FAILURE_MESSAGE)->assertSuccessful();
            $this->assertSame($before, Holiday::orderBy('date')->get()->toArray());
        }

        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $message === HolidaySyncService::FAILURE_MESSAGE
            && isset($context['reason']))->times(4);
    }

    public function test_sync_runs_on_the_second_of_each_month_in_jakarta(): void
    {
        $event = collect(app(Schedule::class)->events())->sole(fn ($event) => str_contains($event->command, 'presensi:sync-holidays'));
        $this->assertSame('30 1 2 * *', $event->expression);
        $this->assertSame('Asia/Jakarta', $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_only_admin_can_list_edit_delete_or_sync_holidays(): void
    {
        $record = Holiday::where('date', '2026-01-01')->sole();
        $this->actingAs(User::factory()->create(['must_change_password' => false]));
        foreach ([
            ['GET', '/admin/hari-libur'],
            ['POST', '/admin/hari-libur'],
            ['PATCH', "/admin/hari-libur/{$record->id}"],
            ['DELETE', "/admin/hari-libur/{$record->id}"],
            ['POST', '/admin/hari-libur/sinkronisasi'],
        ] as [$method, $url]) {
            $this->json($method, $url)->assertForbidden();
        }
        $this->get('/rekap')->assertOk()->assertDontSee('/admin/hari-libur');
    }

    public function test_admin_can_manage_holidays_by_year_and_sync_from_an_empty_year(): void
    {
        $this->travelTo(Carbon::parse('2026-12-12', 'Asia/Jakarta'));
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        $path = '/admin/hari-libur';
        $empty = $path.'?year=2028';

        $this->get($path)->assertOk()->assertSeeText('Tahun Baru 2026 Masehi')->assertDontSeeText('Tahun Baru 2027 Masehi');
        $this->get($path.'?year=2027')->assertOk()->assertSeeText('Tahun Baru 2027 Masehi')->assertDontSeeText('Tahun Baru 2026 Masehi');
        $this->get($empty)->assertOk()->assertSeeText('Data hari libur tahun 2028 belum tersedia.')
            ->assertSeeText('Ambil dari kalender nasional');

        Http::fakeSequence(HolidaySyncService::URL)->push([
            '2028-01-01' => ['holiday' => true, 'summary' => ['Tahun Baru'], 'description' => []],
        ])->push('{');
        $this->from($empty)->post($path.'/sinkronisasi')->assertRedirect($empty)->assertSessionHas('success', '1 tanggal baru ditambahkan.');
        $this->get($empty)->assertOk()->assertSeeText('Tahun Baru');

        $data = ['date' => '2028-01-03', 'name' => 'Libur tambahan', 'type' => 'cuti_bersama'];
        $this->from($empty)->post($path, array_replace($data, ['date' => '2028-01-01', 'name' => '', 'type' => 'lain']))
            ->assertRedirect($empty)->assertSessionHasErrors(['date', 'name', 'type']);
        $this->from($empty)->post($path, array_replace($data, ['date' => '2028-02-30', 'name' => str_repeat('a', 121)]))
            ->assertSessionHasErrors(['date', 'name']);
        $this->from($empty)->post($path, $data)->assertRedirect($empty)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('holidays', $data + ['source' => 'admin']);

        $holiday = Holiday::where('date', $data['date'])->sole();
        $this->get($empty)->assertOk()->assertSeeText($data['name'])->assertSeeText('Cuti bersama')
            ->assertSee('data-drawer-open="catalog-edit-'.$holiday->id.'"', false);
        $this->from($empty)->patch($path.'/'.$holiday->id, array_replace($data, ['date' => '2028-01-01']))
            ->assertRedirect($empty)->assertSessionHasErrors('date');
        $updated = array_replace($data, ['name' => 'Libur diperbarui', 'type' => 'libur_nasional']);
        $this->from($empty)->patch($path.'/'.$holiday->id, $updated)
            ->assertRedirect($empty)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('holidays', $updated + ['source' => 'admin']);
        $this->from($empty)->delete($path.'/'.$holiday->id)->assertRedirect($empty);
        $this->assertModelMissing($holiday);

        $this->from($empty)->post($path.'/sinkronisasi')->assertRedirect($empty)->assertSessionHasErrors('sync');
    }
}
