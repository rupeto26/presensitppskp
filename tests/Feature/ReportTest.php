<?php

namespace Tests\Feature;

use App\Models\EmployeeType;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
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
            ])->assertViewHas('rows', fn ($rows) => $rows->total() === 1);
        } finally {
            date_default_timezone_set($originalTimezone);
        }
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
        $attendance->update(['in_wfh_location_id' => $location->id, 'out_at' => now()->setTime(17, 0),
            'out_mode' => 'WFO', 'out_wifi_outage' => true]);
        $this->actingAs($employee)->get('/rekap')->assertOk()
            ->assertSeeText('WFH · Rumah')->assertSeeText('IP luar, mode gangguan Wi-Fi');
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
        $this->get('/rekap')->assertOk()->assertSeeText('WFH')->assertDontSeeText('WFH · Rumah');
        foreach (['/rekap/unduh', '/rekap/unduh-lengkap'] as $url) {
            $sheet = $this->readSheet($this->get($url)->assertOk());
            $this->assertSame('WFH', $sheet->getCell('F2')->getValue());
        }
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
            ->assertSee('Tidak presensi keluar');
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
