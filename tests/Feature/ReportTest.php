<?php

namespace Tests\Feature;

use App\Models\EmployeeType;
use App\Models\Office;
use App\Models\Unit;
use App\Models\User;
use App\Services\SettingService;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;
use ZipArchive;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_report_period_and_home_use_jakarta_at_month_rollover(): void
    {
        $originalTimezone = date_default_timezone_get();
        date_default_timezone_set('UTC');
        try {
            $this->travelTo(Carbon::parse('2026-12-31 17:01:00', 'UTC'));
            $employee = User::factory()->create(['must_change_password' => false]);
            $employee->attendances()->create(['date' => '2027-01-01', 'in_at' => '2027-01-01 00:01:00']);
            $this->actingAs($employee)->get('/beranda')->assertOk()->assertSeeText('Jumat, 1 Januari 2027');
            $this->get('/rekap')->assertOk()->assertViewHas('filters', [
                'start_date' => '2027-01-01', 'end_date' => '2027-01-01',
            ])->assertViewHas('rows', fn ($rows) => $rows->total() === 1)
                ->assertSee('data-today="2027-01-01"', false)
                ->assertSeeText('Belum presensi')->assertSeeText('Masih bekerja')
                ->assertDontSeeText('Tidak presensi keluar')->assertDontSeeText('Tepat waktu');
        } finally {
            date_default_timezone_set($originalTimezone);
        }
    }

    public function test_period_presets_use_the_get_form_and_keep_other_filters(): void
    {
        $this->travelTo(Carbon::parse('2027-01-31 12:00:00', 'Asia/Jakarta'));
        $unit = Unit::create(['name' => 'Unit preset']);
        $type = EmployeeType::create(['name' => 'Tipe preset']);
        $employee = User::factory()->create(['unit_id' => $unit->id, 'employee_type_id' => $type->id]);
        $filters = [
            'unit_id' => $unit->id,
            'employee_type_id' => $type->id,
            'user_id' => $employee->id,
            'risk_only' => 1,
        ];
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $response = $this->actingAs($admin)->get(route('rekap.index', $filters + ['page' => 2]))->assertOk();
        $xpath = $this->reportXPath($response);
        $form = '//form[@id="report-form" and @method="get"]';
        $this->assertEquals(route('rekap.index'), $xpath->evaluate("string($form/@action)"));
        $this->assertCount(2, $xpath->query("$form//div[@class='period-fallback' and not(@hidden)]//input[@type='date' and @required]"));
        $this->assertCount(1, $xpath->query("$form//input[@name='start_date' and @value='2027-01-01']"));
        $this->assertCount(1, $xpath->query("$form//input[@name='end_date' and @value='2027-01-31']"));
        $this->assertCount(0, $xpath->query("$form//*[@name='page']"));
        $this->assertCount(1, $xpath->query('//dialog[@id="period-panel" and @hidden]//button[@data-period-apply and @form="report-form" and not(@formaction)]'));
        $this->assertCount(2, $xpath->query("$form//button[@data-download and @formaction]"));

        $period = ['start_date' => '2026-12-01', 'end_date' => '2026-12-31'];
        $this->get(route('rekap.index', $period + $filters))->assertOk()
            ->assertViewHas('filters', fn ($actual) => $actual == $period + $filters)
            ->assertViewHas('rows', fn ($rows) => $rows->currentPage() === 1);
    }

    public function test_admin_exports_filter_archived_employees_across_months(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 08:00:00', 'Asia/Jakarta'));
        $unit = Unit::create(['name' => 'Unit arsip']);
        $type = EmployeeType::create(['name' => 'Tipe arsip']);
        $employee = $this->employee('Pegawai nonaktif', ['unit_id' => $unit->id, 'employee_type_id' => $type->id, 'is_active' => false]);
        $employee->attendances()->create(['date' => '2026-11-30', 'in_mode' => 'WFH', 'in_at' => '2026-11-30 08:00:00']);
        $this->employee('Pegawai di luar filter');
        $deleted = User::factory()->create(['name' => 'Pegawai dihapus', 'unit_id' => $unit->id, 'employee_type_id' => $type->id]);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        $this->delete(route('admin.employees.destroy', $deleted))->assertRedirect('/admin/pegawai');
        $this->assertModelMissing($deleted);

        $filters = ['start_date' => '2026-11-30', 'end_date' => '2026-12-01',
            'unit_id' => $unit->id, 'employee_type_id' => $type->id, 'user_id' => $employee->id];
        $this->get(route('rekap.index', $filters))->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 2
            && $rows->every(fn ($row) => $row->user_id === $employee->id))->assertDontSeeText('Pegawai dihapus');
        foreach (['rekap.download' => 'rekap-presensi.xlsx', 'rekap.downloadDetailed' => 'rekap-presensi-lengkap.xlsx'] as $route => $filename) {
            $response = $this->get(route($route, $filters))->assertOk()->assertDownload($filename)
                ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $sheet = $this->readSheet($response);
            $this->assertSame(['2026-11-30', '2026-12-01'], array_column($sheet->rangeToArray('D2:D3'), 0));
            $this->assertSame(['Pegawai nonaktif', 'Pegawai nonaktif'], array_column($sheet->rangeToArray('B2:B3'), 0));
            $this->assertSame(3, $sheet->getHighestDataRow());
        }
    }

    public function test_wfh_names_and_wifi_outages_are_rendered_and_exported(): void
    {
        $employee = $this->employee('Pegawai WFH');
        $location = $employee->wfhLocations()->create(['name' => 'Rumah', 'latitude' => -6.2, 'longitude' => 106.8, 'valid_from' => today()]);
        $attendance = $employee->attendances()->sole();
        $attendance->update(['in_wfh_location_id' => $location->id, 'in_distance_m' => 8200, 'out_at' => now()->setTime(17, 0),
            'out_mode' => 'WFO', 'out_wifi_outage' => true]);
        $this->actingAs($employee)->get('/rekap')->assertOk()
            ->assertSeeText('WFH')->assertSeeText('Rumah')->assertSeeText("8,2\u{00A0}km dari kantor")->assertSeeText('IP luar, mode gangguan Wi-Fi');
        foreach (['/rekap/unduh', '/rekap/unduh-lengkap'] as $url) {
            [$headings, $values] = $this->readSheet($this->get($url)->assertOk())->toArray();
            $row = array_combine($headings, $values);
            $this->assertSame('WFH · Rumah', $row['Lokasi Masuk']);
            $this->assertSame('IP luar, mode gangguan Wi-Fi', $row['Catatan Keluar']);
            if ($url === '/rekap/unduh-lengkap') {
                $this->assertSame('Tidak', $row['Gangguan Wi-Fi Masuk']);
                $this->assertSame('Ya', $row['Gangguan Wi-Fi Keluar']);
            }
        }
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $this->actingAs($admin)->delete("/admin/pegawai/{$employee->id}/lokasi-wfh/{$location->id}")
            ->assertRedirect('/admin/pegawai');
        $this->assertNull($attendance->fresh()->in_wfh_location_id);
        $this->get('/rekap')->assertOk()->assertSeeText('WFH')->assertSeeText("8,2\u{00A0}km dari kantor")->assertDontSeeText('Rumah');
        foreach (['/rekap/unduh', '/rekap/unduh-lengkap'] as $url) {
            $sheet = $this->readSheet($this->get($url)->assertOk());
            $this->assertSame('WFH', $sheet->getCell('F2')->getValue());
        }
    }

    public function test_recap_statuses_use_structured_data_for_each_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-12 12:00:00', 'Asia/Jakarta'));
        $unit = Unit::create(['name' => 'Unit Pengujian Tampilan']);
        $employee = User::factory()->create(['name' => 'Pegawai Rekap v8', 'nik' => '0123456789012345',
            'unit_id' => $unit->id, 'must_change_password' => false]);
        $office = Office::create(['name' => 'Kementerian ATR/BPN', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 150]);
        $days = [
            '2026-12-06' => [0, 0, true, []],
            '2026-12-08' => [59, 0, true, ['Terlambat 59 m']],
            '2026-12-09' => [60, 0, true, ['Terlambat 1 j 0 m']],
            '2026-12-10' => [104, 20, true, ['Terlambat 1 j 44 m', 'Pulang cepat 20 m']],
            '2026-12-11' => [0, 0, false, ['Tidak presensi keluar']],
            '2026-12-12' => [12, 0, false, ['Terlambat 12 m']],
        ];
        foreach ($days as $date => [$late, $early, $complete]) {
            $employee->attendances()->create([
                'date' => $date, 'in_at' => "$date 09:59:12", 'in_mode' => 'WFO', 'in_office_id' => $office->id,
                'in_ip_is_office' => $date !== '2026-12-08', 'in_distance_m' => 35,
                'out_at' => $complete ? "$date 18:11:22" : null,
                'late_minutes' => $late, 'early_leave_minutes' => $early,
            ]);
        }
        $response = $this->actingAs($employee)->get('/rekap')->assertOk()
            ->assertSeeText('Kementerian ATR/BPN')->assertSeeText("35\u{00A0}m")->assertSeeText('IP luar')
            ->assertSeeText('Tidak presensi')->assertSeeText('Belum presensi')
            ->assertSeeText('8 j 12 m')->assertSeeText('6 presensi')
            ->assertDontSee('aria-label="Halaman rekap"', false)->assertDontSee($employee->nik);
        $table = '//table[@aria-label="Rekap Presensi"]';
        $xpath = $this->reportXPath($response);
        $this->assertSame(5, $xpath->query("$table/thead/tr/th[@scope='col']")->length);
        $this->assertSame(0, $xpath->query("$table/thead/tr/th[.='Pegawai']")->length);
        $this->assertSame(1, $xpath->query('//main//h2[.="Pegawai Rekap v8"]')->length);
        $this->assertSame(1, substr_count($response->getContent(), $employee->maskedNik()));
        $this->assertSame(1, substr_count($response->getContent(), $unit->name));
        foreach ($days as $date => [, , $complete, $badges]) {
            $row = "$table/tbody/tr[.//time[@datetime='$date']]";
            $labels = $xpath->query("$row/td[last()]//span[contains(@class, 'admin-badge')]");
            $this->assertSame($badges, array_map(fn ($badge) => trim($badge->textContent), iterator_to_array($labels)));
            $this->assertSame(1, $xpath->query("$row//time[starts-with(@datetime, '{$date}T09:59:12') and @title='09:59:12' and .='09.59']")->length);
            $this->assertSame($complete ? '8 j 12 m' : '-', $xpath->evaluate("string($row/td[last()-1]/span[@class='work-time'])"));
        }
        $this->assertSame(1, $xpath->query("$table/tbody/tr/td[p[.='IP luar']]")->length);
        $this->assertCount(1, $xpath->query("$table//th[contains(@class, 'report-sunday')]/time[@datetime='2026-12-06']"));
        foreach (['Tepat waktu', 'Masih bekerja', 'WFO'] as $label) {
            $this->assertGreaterThan(0, $xpath->query("$table//span[@class='report-plain' and .='$label']")->length);
        }

        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $xpath = $this->reportXPath($this->actingAs($admin)->get('/rekap')->assertOk()
            ->assertSeeText('Daftar presensi')->assertSeeText($employee->nik));
        $this->assertSame(6, $xpath->query("$table/thead/tr/th[@scope='col']")->length);
        $this->assertSame(1, $xpath->query("$table/thead/tr/th[.='Pegawai']")->length);
        $this->assertSame(6, $xpath->query("$table/tbody/tr/td/*[@title='$unit->name']")->length);
    }

    public function test_empty_recap_has_guidance_and_no_pagination(): void
    {
        $this->travelTo(Carbon::parse('2026-12-12 12:00:00', 'Asia/Jakarta'));
        $this->actingAs(User::factory()->create(['must_change_password' => false]))
            ->get('/rekap')->assertOk()->assertSeeText('0 presensi')
            ->assertSeeText('Belum ada presensi pada 1 Des – 12 Des 2026. Pilih periode lain atau longgarkan filter.')
            ->assertDontSee('aria-label="Halaman rekap"', false);
    }

    public function test_recap_shows_missing_check_in_without_changing_excel(): void
    {
        $this->travelTo(Carbon::parse('2026-12-12 18:00:00', 'Asia/Jakarta'));
        $employee = User::factory()->create(['nik' => null, 'unit_id' => null, 'must_change_password' => false]);
        foreach (['2026-12-10', '2026-12-11', '2026-12-12'] as $date) {
            $employee->attendances()->create([
                'date' => $date,
                'in_at' => $date === '2026-12-10' ? "$date 08:00:00" : null,
                'out_at' => "$date 17:00:00",
                'out_risk_score' => $date === '2026-12-12' ? 40 : null,
            ]);
        }

        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        foreach ([$employee, $admin] as $viewer) {
            $xpath = $this->reportXPath($this->actingAs($viewer)->get('/rekap')->assertOk());
            $cards = "//table[@class='report-table']/tbody/tr[@data-mobile-card]";
            foreach (['2026-12-11', '2026-12-12'] as $date) {
                $row = "{$cards}[.//time[@datetime='$date']]";
                $this->assertCount(1, $xpath->query("$row/td[@class='report-side'][1][p='Tidak presensi']"));
                $this->assertCount(1, $xpath->query("$row//span[@class='admin-badge badge-missing' and .='Tidak presensi masuk']"));
                $this->assertCount(0, $xpath->query("$row//span[.='Tepat waktu']"));
            }
            $complete = "{$cards}[.//time[@datetime='2026-12-10']]";
            $this->assertCount(1, $xpath->query("$complete/td[@class='report-side'][1]//time[.='08.00']"));
            $this->assertCount(1, $xpath->query("$complete//span[.='Tepat waktu']"));
            $this->assertCount(1, $xpath->query("$complete//span[@class='work-time' and .='9 j 0 m']"));
            $this->assertCount(0, $xpath->query("$cards/td[@class='report-employee']/p | //h2[@id='report-results-title']/following-sibling::p"));
        }
        $this->assertCount(1, $xpath->query("$cards//span[contains(@class, 'report-risk-badge') and .='Perlu dicek · skor 40 (keluar)']"));

        foreach (['/rekap/unduh', '/rekap/unduh-lengkap'] as $url) {
            $values = $this->readSheet($this->get($url)->assertOk())->toArray();
            $headings = array_shift($values);
            $this->assertCount(3, $values);
            foreach ($values as $index => $cells) {
                $row = array_combine($headings, $cells);
                $this->assertNull($row['NIK']);
                $this->assertNull($row['Unit']);
                $this->assertSame($index === 0 ? '08:00:00' : null, $row['Waktu Masuk']);
                $this->assertSame('17:00:00', $row['Waktu Keluar']);
                $this->assertSame($index === 0 ? '09:00:00' : '00:00:00', $row['Jam kerja']);
                $this->assertSame($index === 2 ? 'Lokasi perlu dicek (skor 40) saat keluar' : null, $row['Keterangan']);
            }
        }
    }

    public function test_employee_recap_title_shows_only_available_identity_fields(): void
    {
        $unit = Unit::create(['name' => 'Unit Pengujian']);
        $employee = User::factory()->create(['nik' => '0123456789012345', 'unit_id' => null, 'must_change_password' => false]);
        $subtitle = "//h2[@id='report-results-title']/following-sibling::p";
        $this->actingAs($employee);
        $xpath = $this->reportXPath($this->get('/rekap')->assertOk());
        $this->assertSame('NIK '.$employee->maskedNik(), $xpath->evaluate("normalize-space($subtitle)"));

        $employee->update(['nik' => '', 'unit_id' => $unit->id]);
        $xpath = $this->reportXPath($this->actingAs($employee->fresh())->get('/rekap')->assertOk());
        $this->assertSame($unit->name, $xpath->evaluate("normalize-space($subtitle)"));
    }

    public function test_recap_query_count_does_not_grow_with_rows(): void
    {
        $this->travelTo(Carbon::parse('2026-12-12 12:00:00', 'Asia/Jakarta'));
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $unit = Unit::create(['name' => 'Unit uji query']);
        $office = Office::create(['name' => 'Kantor uji query', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 150]);
        $addEmployee = function () use ($unit, $office) {
            $employee = User::factory()->create(['unit_id' => $unit->id]);
            $location = $employee->wfhLocations()->create(['name' => 'Rumah', 'latitude' => -6.2, 'longitude' => 106.8,
                'valid_from' => '2026-12-01']);
            $employee->attendances()->create(['date' => '2026-12-12', 'in_at' => '2026-12-12 08:00:00',
                'in_mode' => 'WFO', 'in_office_id' => $office->id, 'in_ip_is_office' => true,
                'out_at' => '2026-12-12 17:00:00', 'out_mode' => 'WFH', 'out_wfh_location_id' => $location->id]);
        };
        $countQueries = function (int $rows): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $this->get('/rekap')->assertOk()->assertViewHas('rows', fn ($page) => $page->total() === $rows);

                return count(DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
            }
        };
        $this->actingAs($admin);
        app(SettingService::class)->all();
        $addEmployee();
        $one = $countQueries(1);
        foreach (range(1, 7) as $index) {
            $addEmployee();
        }
        $this->assertSame($one, $countQueries(8));
    }

    public function test_phase7b_invalid_download_period_is_reported_without_redirect(): void
    {
        $this->actingAs(User::factory()->create(['must_change_password' => false]));
        foreach (['/rekap/unduh', '/rekap/unduh-lengkap'] as $url) {
            $this->from('https://example.test/rekap')
                ->get($url.'?start_date=2026-01-01&end_date=2026-04-04')
                ->assertUnprocessable()->assertSeeText('Periode rekap maksimal 93 hari');
        }
    }

    public function test_phase7b_empty_downloads_have_headers_and_no_rows(): void
    {
        $this->actingAs(User::factory()->create(['must_change_password' => false]));
        foreach (['/rekap/unduh', '/rekap/unduh-lengkap'] as $url) {
            $sheet = $this->readSheet($this->get($url)->assertOk());
            $this->assertSame('NIK', $sheet->getCell('A1')->getValue());
            $this->assertSame(1, $sheet->getHighestDataRow());
        }
    }

    public function test_A04_employee_filter_excludes_admins_without_attendance(): void
    {
        $employee = User::factory()->create(['name' => 'Pegawai Tanpa Presensi']);
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        User::factory()->create(['name' => 'Admin Tanpa Presensi', 'role' => 'admin']);

        $this->actingAs($admin)->get('/rekap')->assertOk()
            ->assertViewHas('employees', fn ($options) => $options->modelKeys() === [$employee->id])
            ->assertSeeText($employee->name)->assertDontSeeText('Admin Tanpa Presensi');
    }

    public function test_A05_promotion_blocks_attendance_and_preserves_history_and_reference(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 12, 10));
        $path = UploadedFile::fake()->image('wajah.jpg')->store('reference-photos', 'local');
        $descriptor = array_fill(0, 128, 0);
        $employee = $this->employee('Pegawai Dipromosikan', ['reference_photo_path' => $path, 'face_descriptor' => $descriptor]);
        $oldAttendance = $employee->attendances()->sole();
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);

        $this->actingAs($admin)->get('/admin/pegawai')->assertOk()->assertSee('data-drawer-open="employee-face-'.$employee->id.'"', false);
        $this->patch('/admin/pegawai/'.$employee->id, ['role' => 'admin'])->assertRedirect('/admin/pegawai')->assertSessionHasNoErrors();
        $this->get('/admin/pegawai')->assertOk()->assertDontSee('data-drawer-open="employee-face-'.$employee->id.'"', false);

        $promoted = $employee->fresh();
        $this->assertSame($path, $promoted->reference_photo_path);
        $this->assertSame($descriptor, $promoted->face_descriptor);
        Storage::disk('local')->assertExists($path);

        $this->actingAs($promoted)->get('/presensi')->assertForbidden();
        $this->postJson('/presensi')->assertForbidden();
        $this->assertDatabaseCount('attendances', 1);

        $this->get('/rekap')->assertOk()
            ->assertViewHas('employees', fn ($options) => $options->modelKeys() === [$promoted->id]);
        $this->get('/rekap?user_id='.$promoted->id)->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->sole()->is($oldAttendance));
        foreach (['/rekap/unduh', '/rekap/unduh-lengkap'] as $url) {
            $sheet = $this->readSheet($this->get($url)->assertOk());
            $this->assertSame($promoted->name, $sheet->getCell('B2')->getValue());
            $this->assertSame(2, $sheet->getHighestDataRow());
        }
    }

    public function test_employees_only_see_and_export_their_own_attendance(): void
    {
        $employee = $this->employee('=1+2', ['nik' => '0123456789012345']);
        $other = $this->employee('Pegawai Lain', ['nik' => '9876543210987654']);
        $this->actingAs($employee);
        $query = '?user_id='.$other->id;

        $this->get('/rekap'.$query)->assertOk()->assertSee('=1+2')->assertDontSee('Pegawai Lain')
            ->assertSeeText('NIK')->assertSeeText('••••••••••••2345')->assertDontSee($employee->nik)->assertDontSee($other->nik)
            ->assertSee('Masih bekerja');
        $this->get('/profil')->assertOk()->assertSeeText('••••••••••••2345')->assertDontSee($employee->nik)->assertDontSee($other->nik);
        $this->get('/admin/pegawai?cari='.$other->nik)->assertForbidden();
        $this->getJson('/presensi/status')->assertOk()->assertJsonStructure(['attendance', 'offices'])
            ->assertDontSee('"nik"', false)->assertDontSee($employee->nik);
        $this->assertArrayNotHasKey('nik', $employee->toArray());

        $basic = $this->readSheet($this->get('/rekap/unduh'.$query)->assertDownload('rekap-presensi.xlsx'));
        $this->assertSame('NIK', $basic->getCell('A1')->getValue());
        $this->assertSame($employee->nik, $basic->getCell('A2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $basic->getCell('A2')->getDataType());
        $this->assertSame('=1+2', $basic->getCell('B2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $basic->getCell('B2')->getDataType());
        $this->assertSame('00:00:00', $basic->getCell('O2')->getValue());
        $this->assertSame([
            ['NIK', 'Nama', 'Unit', 'Tanggal', 'Waktu Masuk', 'Lokasi Masuk', 'Jarak ke kantor (m) Masuk',
                'IP Kantor/Luar Masuk', 'Catatan Masuk', 'Waktu Keluar', 'Lokasi Keluar', 'Jarak ke kantor (m) Keluar',
                'IP Kantor/Luar Keluar', 'Catatan Keluar', 'Jam kerja', 'Keterangan'],
            [$employee->nik, '=1+2', null, now()->toDateString(), '08:00:00', 'WFH', null, 'Luar', null,
                null, null, null, null, null, '00:00:00', 'Tidak presensi keluar'],
        ], $basic->toArray());
        $this->assertSame('A2', $basic->getFreezePane());
        $this->assertSame(2, $basic->getHighestDataRow());

        $detailed = $this->readSheet($this->get('/rekap/unduh-lengkap'.$query)->assertDownload('rekap-presensi-lengkap.xlsx'));
        $this->assertSame('NIK', $detailed->getCell('A1')->getValue());
        $this->assertSame($employee->nik, $detailed->getCell('A2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $detailed->getCell('A2')->getDataType());
        $this->assertSame('Alamat IP Masuk', $detailed->getCell('M1')->getValue());
        $this->assertSame('2001:db8::1', $detailed->getCell('M2')->getValue());
        $this->assertSame(2, $detailed->getHighestDataRow());
    }

    public function test_admin_can_filter_all_records_and_is_limited_to_93_days(): void
    {
        $this->travelTo(now()->setDate(2026, 4, 3));
        $unit = Unit::create(['name' => 'Unit A']);
        $type = EmployeeType::create(['name' => 'Tipe A']);
        $first = $this->employee('Pegawai Pertama', ['unit_id' => $unit->id, 'employee_type_id' => $type->id]);
        $second = $this->employee('Pegawai Kedua', ['nik' => '9876543210987654']);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));

        $this->get('/rekap')->assertOk()->assertSeeText('Pegawai Pertama')->assertSeeText('Pegawai Kedua')->assertSeeText($second->nik);
        foreach (['unit_id' => $unit->id, 'employee_type_id' => $type->id, 'user_id' => $first->id] as $filter => $id) {
            $response = $this->get('/rekap?'.$filter.'='.$id)->assertOk();
            $response->assertViewHas('rows', fn ($rows) => $rows->total() === 1 && $rows->first()->user_id === $first->id);
        }
        $this->get('/rekap?start_date=2026-01-01&end_date=2026-04-03')->assertOk();
        $this->getJson('/rekap/unduh?start_date=2026-01-01&end_date=2026-04-04')
            ->assertUnprocessable()->assertJsonValidationErrors('end_date');
    }

    public function test_admin_report_pagination_retains_the_period_and_employee_filter(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->setTime(12, 0));
        $employee = $this->employee('Pegawai arsip');
        $this->employee('Pegawai lain');
        foreach (range(1, 50) as $daysAgo) {
            $date = now()->subDays($daysAgo);
            $employee->attendances()->create(['date' => $date->toDateString(), 'in_at' => $date->setTime(8, 0), 'in_mode' => 'WFH']);
        }
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        $filters = ['start_date' => '2026-10-22', 'end_date' => '2026-12-11', 'user_id' => $employee->id];
        $next = route('rekap.index', $filters + ['page' => 2]);

        $this->get(route('rekap.index', $filters))->assertOk()->assertSee($next)
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 51 && $rows->count() === 50);
        $this->get($next)->assertOk()->assertViewHas('rows', fn ($rows) => $rows->currentPage() === 2
            && $rows->count() === 1 && $rows->first()->user_id === $employee->id
            && $rows->first()->date->toDateString() === '2026-12-11');
    }

    private function reportXPath(TestResponse $response): DOMXPath
    {
        $dom = new DOMDocument;
        $dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

        return new DOMXPath($dom);
    }

    private function employee(string $name, array $data = []): User
    {
        $employee = User::factory()->create($data + [
            'name' => $name,
            'must_change_password' => false,
        ]);
        $employee->attendances()->create([
            'date' => now()->toDateString(),
            'in_at' => now()->setTime(8, 0),
            'in_mode' => 'WFH',
            'in_ip' => '2001:db8::1',
            'in_latitude' => -6.2,
        ]);

        return $employee;
    }

    private function readSheet(TestResponse $response)
    {
        $file = tempnam(sys_get_temp_dir(), 'presensi-');
        try {
            file_put_contents($file, $response->streamedContent());
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($file, ZipArchive::CHECKCONS));
            try {
                foreach (['[Content_Types].xml', 'xl/workbook.xml', 'xl/worksheets/sheet1.xml'] as $entry) {
                    $xml = $zip->getFromName($entry);
                    $this->assertIsString($xml, $entry);
                    $this->assertInstanceOf(\SimpleXMLElement::class, simplexml_load_string($xml, options: LIBXML_NONET), $entry);
                }
            } finally {
                $zip->close();
            }

            return IOFactory::load($file)->getActiveSheet();
        } finally {
            unlink($file);
        }
    }
}
