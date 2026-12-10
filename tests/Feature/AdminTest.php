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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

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

        $employee->update(['password' => 'sandi-sudah-diganti', 'must_change_password' => false]);
        $this->post($url.'/reset-password')->assertRedirect('/admin/pegawai');
        $this->assertTrue($employee->fresh()->must_change_password);
        $this->assertTrue(Hash::check(User::DEFAULT_PASSWORD, $employee->fresh()->password));
        $this->delete($url)->assertRedirect('/admin/pegawai');
        Storage::disk('local')->assertMissing($employee->reference_photo_path);
        $this->assertModelMissing($employee);
    }

    public function test_seeder_creates_defaults_and_office_idempotently(): void
    {
        $this->seed();
        $this->seed();
        $this->assertSame(['Kontrak', 'Programmer'], EmployeeType::orderBy('name')->pluck('name')->all());
        $this->assertDatabaseCount('settings', 9);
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
