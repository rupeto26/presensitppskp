<?php

namespace Tests\Feature;

use App\Models\EmployeeType;
use App\Models\Office;
use App\Models\Unit;
use App\Models\User;
use App\Services\SettingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_sees_own_identity_masked_nik_registered_face_and_password_link(): void
    {
        $disk = Storage::fake('local');
        $disk->put('reference-photos/reference.jpg', 'foto');
        $employee = User::factory()->create([
            'name' => 'Dewi Maharani', 'username' => 'dewi.m', 'nik' => '3200123456789012', 'email' => 'dewi@example.test',
            'unit_id' => Unit::create(['name' => 'Penanganan Konflik'])->id,
            'employee_type_id' => EmployeeType::create(['name' => 'PNS'])->id,
            'must_change_password' => false,
            'reference_photo_path' => 'reference-photos/reference.jpg', 'face_descriptor' => array_fill(0, 128, 0.1),
        ]);

        $this->actingAs($employee)->get(route('profil'))->assertOk()
            ->assertSeeTextInOrder(['Dewi Maharani', 'PNS, Penanganan Konflik', 'Nama pengguna', 'dewi.m', 'NIK', '••••••••••••9012', 'Alamat surel', 'dewi@example.test'])
            ->assertSeeText('Wajah terdaftar')
            ->assertSee('src="'.route('reference.photo', $employee).'"', false)
            ->assertSee('alt="Foto wajah referensi"', false)
            ->assertSee('class="button secondary profile-password" href="'.route('password.edit').'"', false)
            ->assertDontSee($employee->nik)
            ->assertDontSeeText('Belum diisi');
    }

    public function test_missing_data_and_missing_photo_have_readable_fallbacks(): void
    {
        $disk = Storage::fake('local');
        $employee = User::factory()->create([
            'name' => 'Dewi Maharani', 'must_change_password' => false,
            'employee_type_id' => EmployeeType::create(['name' => 'PNS'])->id,
            'face_descriptor' => array_fill(0, 128, 0.1),
        ]);

        $this->actingAs($employee)->get(route('profil'))->assertOk()
            ->assertSeeText('NIK dan unit kerja belum diisi. Hubungi admin untuk melengkapinya.')
            ->assertSee('class="profile-affiliation">PNS</p>', false)
            ->assertSeeText('Belum ada lokasi WFH. Presensi hanya di kantor.')
            ->assertSeeText('Wajah belum terdaftar')
            ->assertSee('aria-hidden="true">DM</span>', false);

        $employee->update(['reference_photo_path' => 'reference-photos/missing.jpg']);
        $this->get(route('profil'))->assertOk()
            ->assertSeeText('Wajah belum terdaftar')
            ->assertSee('aria-hidden="true">DM</span>', false)
            ->assertDontSee(route('reference.photo', $employee));

        $disk->put($employee->reference_photo_path, 'foto');
        $employee->update(['face_descriptor' => null]);
        $this->get(route('profil'))->assertOk()
            ->assertSee(route('reference.photo', $employee))
            ->assertSeeText('Wajah belum terdaftar');

        $employee->update(['face_descriptor' => [0.1]]);
        $this->get(route('profil'))->assertOk()->assertSeeText('Wajah belum terdaftar');
    }

    public function test_affiliation_omits_missing_values_and_is_hidden_when_empty(): void
    {
        $employee = User::factory()->create([
            'must_change_password' => false,
            'unit_id' => Unit::create(['name' => 'Sekretariat'])->id,
        ]);

        $this->actingAs($employee)->get(route('profil'))->assertOk()
            ->assertSee('class="profile-affiliation">Sekretariat</p>', false)
            ->assertSeeText('NIK dan tipe pegawai belum diisi.');

        $employee->update(['unit_id' => null]);
        $this->actingAs($employee->fresh())->get(route('profil'))->assertOk()
            ->assertDontSee('class="profile-affiliation"', false)
            ->assertSeeText('NIK, unit kerja dan tipe pegawai belum diisi.');
    }

    public function test_employee_sees_only_active_offices_and_own_current_and_upcoming_wfh_locations(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-12 00:00:00', 'Asia/Jakarta')->utc());
        $employee = User::factory()->create(['must_change_password' => false]);
        $other = User::factory()->create(['role' => 'admin', 'name' => 'Admin Gangguan Rahasia']);
        $officeValues = ['latitude' => -6.234567, 'longitude' => 106.876543, 'radius_m' => 120];
        Office::create(['name' => 'Kantor Zeta'] + $officeValues);
        $outage = Office::create([
            'name' => 'Kantor Alfa', 'wifi_outage_until' => now()->addHour(),
            'wifi_outage_reason' => 'Alasan Gangguan Rahasia', 'wifi_outage_by' => $other->id,
        ] + $officeValues);
        $outage->ips()->create(['cidr' => '192.0.2.84/32', 'label' => 'IP Gangguan Rahasia']);
        Office::create(['name' => 'Kantor Nonaktif', 'is_active' => false] + $officeValues);
        $this->wfh($employee, 'WFH Tanpa Batas', '2026-12-10');
        $this->wfh($employee, 'WFH Hari Pertama', '2026-12-12', '2026-12-13');
        $this->wfh($employee, 'WFH Hari Terakhir', '2026-12-11', '2026-12-12');
        $this->wfh($employee, 'WFH Mendatang', '2026-12-14');
        $this->wfh($employee, 'WFH Kedaluwarsa', '2026-12-10', '2026-12-11');
        $this->wfh($employee, 'WFH Nonaktif', '2026-12-10', active: false);
        $this->wfh($other, 'WFH Akun Lain', '2026-12-10');

        $this->actingAs($employee)->get(route('profil'))->assertOk()
            ->assertSeeTextInOrder(['Lokasi presensi', 'Kantor Alfa', 'Dalam radius 120 m, Wi-Fi kantor sedang gangguan',
                'Kantor Zeta', 'Dalam radius 120 m dengan Wi-Fi kantor',
                'WFH Tanpa Batas', 'Berlaku sekarang', 'Sejak 10 Des 2026, tanpa batas akhir',
                'WFH Hari Pertama', 'Berlaku sekarang', '12 Des 2026 – 13 Des 2026',
                'WFH Hari Terakhir', 'Berlaku sekarang', '11 Des 2026 – 12 Des 2026', 'WFH Mendatang'])
            ->assertSee('class="profile-upcoming">Mulai 14 Des 2026</span>', false)
            ->assertDontSee(['Kantor Nonaktif', 'WFH Kedaluwarsa', 'WFH Nonaktif', 'WFH Akun Lain', 'Belum ada lokasi WFH.',
                'Alasan Gangguan Rahasia', 'Admin Gangguan Rahasia', 'IP Gangguan Rahasia',
                '-6.234567', '106.876543', '-6.345678', '106.765432', '192.0.2.84']);

        app(SettingService::class)->update(['wfh_allowed' => '0']);

        $response = $this->get(route('profil'))->assertOk()
            ->assertSeeText('Kantor Alfa')
            ->assertSeeText('Presensi WFH sedang tidak diizinkan')
            ->assertDontSee(['WFH Tanpa Batas', 'WFH Hari Pertama', 'WFH Hari Terakhir', 'WFH Mendatang', 'Belum ada lokasi WFH.']);
        $this->assertSame(1, substr_count($response->getContent(), 'Presensi WFH sedang tidak diizinkan'));
    }

    public function test_admin_sees_own_full_nik_and_link_for_missing_data_without_employee_sections(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin', 'nik' => '3200123456789012', 'must_change_password' => false,
        ]);
        $this->wfh($admin, 'WFH Admin Tersembunyi', '2026-12-10');

        $this->actingAs($admin)->get(route('profil'))->assertOk()
            ->assertSeeText($admin->nik)
            ->assertDontSee('class="profile-note"', false)
            ->assertDontSee('class="profile-affiliation"', false)
            ->assertDontSee(['Lokasi presensi', 'WFH Admin Tersembunyi', 'Wajah terdaftar', 'Wajah belum terdaftar']);

        $admin->update(['nik' => null]);
        $this->get(route('profil'))->assertOk()
            ->assertSee('NIK belum diisi. Lengkapi lewat menu <a href="'.route('admin.employees.index').'">Pegawai &amp; admin</a>.', false);
    }

    private function wfh(User $employee, string $name, string $from, ?string $until = null, bool $active = true): void
    {
        $employee->wfhLocations()->create([
            'name' => $name, 'latitude' => -6.345678, 'longitude' => 106.765432, 'radius_m' => 100,
            'valid_from' => $from, 'valid_until' => $until, 'is_active' => $active,
        ]);
    }
}
