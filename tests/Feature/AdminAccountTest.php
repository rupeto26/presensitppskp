<?php

namespace Tests\Feature;

use App\Models\EmployeeType;
use App\Models\Office;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_wfh_location_management(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $employee = User::factory()->create(['must_change_password' => false]);
        $url = "/admin/pegawai/{$employee->id}/lokasi-wfh";
        $valid = ['name' => 'Rumah', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100, 'is_active' => 1,
            'valid_from' => '2020-01-01', 'valid_until' => '2020-01-02'];
        $this->actingAs($admin);
        foreach (['name' => ['', str_repeat('A', 101)], 'latitude' => [-91, 91], 'longitude' => [-181, 181],
            'radius_m' => [19, 1001, 22.5], 'is_active' => [2], 'valid_from' => ['', '2020-01-1', '2020-02-30'],
            'valid_until' => ['02/01/2020']] as $field => $values) {
            foreach ($values as $value) {
                $this->postJson($url, array_replace($valid, [$field => $value]))
                    ->assertUnprocessable()->assertJsonValidationErrors($field);
            }
        }
        $this->postJson($url, array_replace($valid, ['valid_until' => '2019-12-31']))
            ->assertUnprocessable()->assertJsonValidationErrors('valid_until')
            ->assertJsonPath('errors.valid_until.0', 'Tanggal berakhir tidak boleh sebelum tanggal mulai.');
        $this->post($url, array_replace($valid, ['name' => '']))->assertRedirect('/admin/pegawai')
            ->assertSessionHasInput('_form', "wfh-{$employee->id}");
        $this->assertMatchesRegularExpression('/id="wfh-'.$employee->id.'"[^>]*data-drawer-autoopen/', $this->get('/admin/pegawai')->getContent());
        for ($i = 0; $i < 5; $i++) {
            $this->post($url, $valid)->assertRedirect('/admin/pegawai')->assertSessionHasNoErrors();
        }
        $this->postJson($url, $valid)->assertUnprocessable()->assertJsonPath('message', 'Maksimal 5 lokasi WFH per pegawai.');
        $this->get('/admin/pegawai')->assertSeeText('Maksimal 5 lokasi. Hapus salah satu untuk menambah.')
            ->assertDontSee('data-wfh-form="wfh-'.$employee->id.'"', false);
        $location = $employee->wfhLocations()->firstOrFail();
        $this->assertSame('2020-01-01', $location->valid_from->toDateString());
        $this->assertSame('2020-01-02', $location->valid_until->toDateString());
        $this->patch("$url/{$location->id}", array_replace($valid, ['name' => '']))->assertRedirect('/admin/pegawai')
            ->assertSessionHasInput('_form', "wfh-{$employee->id}-{$location->id}");
        $this->assertMatchesRegularExpression('/id="wfh-'.$employee->id.'"[^>]*data-drawer-autoopen/', $this->get('/admin/pegawai')->getContent());
        $this->patch("$url/{$location->id}", array_replace($valid, [
            'name' => 'Rumah baru', 'valid_from' => '2099-01-01', 'valid_until' => '',
        ]))
            ->assertRedirect('/admin/pegawai')->assertSessionHasNoErrors();
        $location->refresh();
        $this->assertSame('Rumah baru', $location->name);
        $this->assertSame('2099-01-01', $location->valid_from->toDateString());
        $this->assertNull($location->valid_until);
        $other = User::factory()->create();
        $this->patchJson("/admin/pegawai/{$other->id}/lokasi-wfh/{$location->id}", $valid)->assertNotFound();
        $this->deleteJson("/admin/pegawai/{$other->id}/lokasi-wfh/{$location->id}")->assertNotFound();
        $this->postJson("/admin/pegawai/{$admin->id}/lokasi-wfh", $valid)->assertNotFound();
        $this->delete("$url/{$location->id}")->assertRedirect('/admin/pegawai');
        $this->assertModelMissing($location);
        $this->actingAs($employee)->postJson($url, $valid)->assertForbidden();
        $this->actingAs($admin)->delete("/admin/pegawai/{$employee->id}")->assertRedirect('/admin/pegawai');
        $this->assertDatabaseCount('wfh_locations', 0);
    }

    public function test_phase7b_catalog_create_reports_a_name_taken_after_validation(): void
    {
        Unit::creating(function (Unit $unit) {
            Unit::withoutEvents(fn () => Unit::create(['name' => $unit->name]));
        });
        $this->actingAs($this->admin())->postJson('/admin/unit', ['name' => 'Unit baru'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertSame(1, Unit::where('name', 'Unit baru')->count());
    }

    public function test_phase7b_account_create_reports_a_username_taken_after_validation(): void
    {
        $admin = $this->admin();
        User::creating(function (User $record) {
            if ($record->username === 'nama-baru') {
                User::withoutEvents(fn () => User::factory()->create(['username' => $record->username]));
            }
        });
        $this->actingAs($admin)->postJson('/admin/pegawai', $this->accountFields('nama-baru'))
            ->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->assertSame(1, User::where('username', 'nama-baru')->count());
    }

    public function test_phase7b_account_create_reports_unit_deleted_after_validation(): void
    {
        $admin = $this->admin();
        $unit = Unit::create(['name' => 'Unit sementara']);
        User::creating(function (User $record) use ($unit) {
            if ($record->username === 'nama-baru') {
                $unit->delete();
            }
        });
        $this->actingAs($admin)->postJson('/admin/pegawai', ['unit_id' => $unit->id] + $this->accountFields('nama-baru'))
            ->assertUnprocessable()->assertJsonValidationErrors('unit_id');
        $this->assertDatabaseMissing('users', ['username' => 'nama-baru']);
    }

    public function test_phase7b_promotion_during_face_upload_preserves_existing_reference(): void
    {
        Storage::fake('local');
        $oldPath = UploadedFile::fake()->image('lama.jpg')->store('reference-photos', 'local');
        $oldDescriptor = array_fill(0, 128, 0);
        $employee = User::factory()->create(['reference_photo_path' => $oldPath, 'face_descriptor' => $oldDescriptor]);
        User::retrieved(function (User $record) use ($employee) {
            if ($record->is($employee)) {
                User::whereKey($employee->id)->update(['role' => 'admin']);
            }
        });
        $this->actingAs($this->admin())->post('/admin/pegawai/'.$employee->id.'/wajah', [
            'face_descriptor' => array_fill(0, 128, 1),
            'reference_photo' => UploadedFile::fake()->image('baru.jpg'),
        ], ['Accept' => 'application/json'])->assertNotFound();
        $this->assertSame($oldDescriptor, $employee->fresh()->face_descriptor);
        $this->assertSame([$oldPath], Storage::disk('local')->allFiles());
    }

    public function test_phase7b_non_scalar_search_is_rejected(): void
    {
        $this->actingAs($this->admin())->getJson('/admin/pegawai?cari[]=nama')
            ->assertUnprocessable()->assertJsonValidationErrors('cari');
    }

    public function test_phase7b_out_of_range_catalog_id_returns_not_found(): void
    {
        $this->actingAs($this->admin())->deleteJson('/admin/unit/999999999999999999999')
            ->assertNotFound();
    }

    public function test_phase7b_reset_clears_remember_token_and_ends_session_on_root(): void
    {
        $employee = User::factory()->create(['must_change_password' => false]);
        $session = $this->loginSession($employee);
        $this->startGuestRequest();
        $this->actingAs($this->admin())->post('/admin/pegawai/'.$employee->id.'/reset-password')
            ->assertRedirect('/admin/pegawai');

        $this->startGuestRequest();
        $this->withCookie(config('session.cookie'), $session)->get('/')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNull($employee->fresh()->remember_token);
    }

    public function test_phase7b_employee_validation_and_attendance_prevent_data_loss(): void
    {
        Storage::fake('local');
        $employee = User::factory()->create(['username' => 'siti', 'email' => 'siti@example.test']);
        $employee->attendances()->create(['date' => now()->toDateString()]);
        $this->actingAs($this->admin());
        $this->postJson('/admin/pegawai', [
            'email' => $employee->email, 'unit_id' => 123456, 'employee_type_id' => 123456,
        ] + $this->accountFields('SITI'))->assertUnprocessable()
            ->assertJsonValidationErrors(['username', 'email', 'unit_id', 'employee_type_id']);
        $this->post('/admin/pegawai/'.$employee->id.'/wajah', [
            'face_descriptor' => array_fill(0, 128, 0),
            'reference_photo' => UploadedFile::fake()->create('teks.jpg', 1, 'text/plain'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('reference_photo');
        $this->delete('/admin/pegawai/'.$employee->id)->assertSessionHasErrors('pegawai');
        $this->assertModelExists($employee);
        $this->assertDatabaseCount('attendances', 1);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_phase7b_employee_mobile_unit_label_has_a_separator(): void
    {
        $admin = $this->admin();
        $unit = Unit::create(['name' => 'Sekretariat']);
        User::factory()->create(['unit_id' => $unit->id]);

        $this->actingAs($admin)->get('/admin/pegawai')->assertOk()
            ->assertSee('<span class="mobile-label">Unit kerja: </span>Sekretariat', false)
            ->assertSee('<span class="mobile-label">Unit kerja: </span>-', false);
    }

    public function test_v7_invalid_create_reopens_only_its_drawer_with_old_input(): void
    {
        $employee = User::factory()->create(['username' => 'budi']);
        $list = '/admin/pegawai?cari=budi&page=1';
        $this->actingAs($this->admin())->from($list)->post('/admin/pegawai', [
            '_form' => 'create', 'name' => 'Isian baru', 'is_active' => '1',
        ])->assertRedirect($list)->assertSessionHasErrors('username')
            ->assertSessionHasInput('_form', 'create')->assertSessionHasInput('name', 'Isian baru');

        $html = $this->withCookie(config('session.cookie'), session()->getId())->get($list)->assertOk()
            ->assertSee('value="Isian baru"', false)->assertSee('aria-describedby="employee-create-username-error"', false)
            ->assertSee('value="'.$employee->name.'"', false)->getContent();
        $this->assertMatchesRegularExpression('/<dialog [^>]*id="employee-create"[^>]*data-drawer-autoopen/', $html);
        $this->assertSame(1, substr_count($html, 'data-drawer-autoopen'));
        $this->assertSame(1, substr_count($html, 'value="Isian baru"'));
    }

    public function test_v7_update_preserves_list_and_highlights_the_record(): void
    {
        $employee = User::factory()->create(['username' => 'budi']);
        $list = '/admin/pegawai?cari=budi&page=1';
        $this->actingAs($this->admin())->from($list)->patch('/admin/pegawai/'.$employee->id, ['name' => 'Budi Baru'])
            ->assertRedirect($list)->assertSessionHas('highlight', $employee->id);
        $html = $this->withCookie(config('session.cookie'), session()->getId())->get($list)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-row-id="'.$employee->id.'"\s+data-row-highlight/', $html);
    }

    public function test_v7_redirect_rejects_external_and_other_list_urls(): void
    {
        $employee = User::factory()->create();
        $this->actingAs($this->admin());
        foreach (['https://example.org/admin/pegawai?cari=budi', '/admin/unit?page=2'] as $previous) {
            $this->from($previous)->patch('/admin/pegawai/'.$employee->id, ['name' => 'Budi Baru'])
                ->assertRedirect('/admin/pegawai')->assertSessionHas('highlight', $employee->id);
        }
        $this->from('/admin/kantor?page=2')->post('/admin/unit', ['name' => 'Unit baru'])
            ->assertRedirect('/admin/unit')->assertSessionHas('highlight', Unit::where('name', 'Unit baru')->sole()->id);
    }

    public function test_v7_admin_pages_show_list_actions_badges_and_reset(): void
    {
        User::factory()->create(['role' => 'pegawai', 'is_active' => true]);
        Office::create(['name' => 'Kantor uji', 'latitude' => -6, 'longitude' => 106, 'radius_m' => 200, 'is_active' => true]);
        $this->actingAs($this->admin())->get('/admin/pegawai')->assertOk()
            ->assertSee('data-drawer-open="employee-create"', false)->assertSee('popovertarget=', false)
            ->assertSee(' popover', false)->assertSeeText('Aktif')->assertDontSeeText('Edit akun');
        $this->get('/admin/kantor')->assertOk()->assertSeeText('200 m')
            ->assertSeeText('Tambah kantor')->assertSee('data-drawer-open="catalog-create"', false);
        $this->get(route('admin.settings.index'))->assertOk()->assertSeeText('Pulihkan bawaan');
    }

    public function test_P01_new_employee_gets_hashed_default_password_and_must_change_it(): void
    {
        $this->actingAs($this->admin())->post('/admin/pegawai', $this->accountFields())->assertRedirect('/admin/pegawai');
        $employee = User::where('username', 'siti')->sole();
        $this->assertSame('pegawai', $employee->role);
        $this->assertTrue($employee->must_change_password);
        $this->assertTrue(Hash::check(User::DEFAULT_PASSWORD, $employee->password));
        $this->startGuestRequest();

        $this->post('/login', ['username' => $employee->username, 'password' => User::DEFAULT_PASSWORD])->assertRedirect('/ganti-password');
        $this->assertAuthenticatedAs($employee);
        $this->get('/presensi')->assertRedirect('/ganti-password');
    }

    public function test_P02_duplicate_username_or_nik_is_rejected_except_for_same_account(): void
    {
        $this->actingAs($this->admin());
        $first = User::factory()->create(['username' => 'siti', 'nik' => '0012345678901234']);
        $second = User::factory()->create(['username' => 'dina', 'nik' => '0023456789012345']);
        foreach (['username' => 'SITI', 'nik' => $first->nik] as $field => $value) {
            $this->postJson('/admin/pegawai', [$field => $value] + $this->accountFields('baru'))->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->patchJson('/admin/pegawai/'.$second->id, [$field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->patchJson('/admin/pegawai/'.$second->id, ['nik' => $first->nik])
            ->assertJsonPath('errors.nik.0', 'NIK sudah digunakan oleh akun lain.');
        $this->patch('/admin/pegawai/'.$first->id, ['username' => 'SITI', 'nik' => $first->nik, 'name' => 'Siti Baru'])
            ->assertRedirect('/admin/pegawai')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['id' => $first->id, 'username' => 'siti', 'nik' => '0012345678901234', 'name' => 'Siti Baru']);
        $this->assertDatabaseHas('users', ['id' => $second->id, 'username' => 'dina', 'nik' => '0023456789012345']);
    }

    public function test_nik_is_optional_and_must_be_a_string_of_exactly_sixteen_digits(): void
    {
        $this->actingAs($this->admin());

        foreach (['012345678901234', '01234567890123456', '012345678901234A'] as $invalid) {
            $this->postJson('/admin/pegawai', ['nik' => $invalid] + $this->accountFields())
                ->assertUnprocessable()->assertJsonPath('errors.nik.0', 'NIK harus terdiri dari tepat 16 digit angka.');
        }

        $nik = '0123456789012345';
        $this->post('/admin/pegawai', ['nik' => $nik] + $this->accountFields())
            ->assertRedirect('/admin/pegawai')->assertSessionHasNoErrors();
        $this->assertSame($nik, DB::table('users')->where('username', 'siti')->value('nik'));
        $this->get('/admin/pegawai?cari='.$nik)->assertOk()
            ->assertViewHas('employees', fn ($employees) => $employees->total() === 1 && $employees->first()->username === 'siti');

        $this->post('/admin/pegawai', ['nik' => null] + $this->accountFields('tanpa-nik'))
            ->assertRedirect('/admin/pegawai?cari='.$nik)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['username' => 'tanpa-nik', 'nik' => null]);
    }

    public function test_P03_admin_password_reset_invalidates_employee_session(): void
    {
        $employee = User::factory()->create(['must_change_password' => false]);
        $session = $this->loginSession($employee);

        $this->startGuestRequest();
        $this->actingAs($this->admin())->post('/admin/pegawai/'.$employee->id.'/reset-password')->assertRedirect('/admin/pegawai')->assertSessionHasNoErrors();
        $this->assertTrue($employee->fresh()->must_change_password);
        $this->assertTrue(Hash::check(User::DEFAULT_PASSWORD, $employee->fresh()->password));

        $this->startGuestRequest();
        $this->withCookie(config('session.cookie'), $session)->get('/ganti-password')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login', ['username' => $employee->username, 'password' => User::DEFAULT_PASSWORD])->assertRedirect('/ganti-password');
    }

    public function test_P04_disabled_account_cannot_log_in_and_loses_html_and_json_sessions(): void
    {
        $employee = User::factory()->create(['must_change_password' => false]);
        $browser = $this->loginSession($employee);
        $this->startGuestRequest();
        $api = $this->loginSession($employee);
        $this->assertNotSame($browser, $api);

        $this->startGuestRequest();
        $this->actingAs($this->admin())->patch('/admin/pegawai/'.$employee->id, ['is_active' => false])
            ->assertRedirect('/admin/pegawai')->assertSessionHasNoErrors();
        $this->assertFalse($employee->fresh()->is_active);

        $this->startGuestRequest();
        $this->withCookie(config('session.cookie'), $browser)->get('/rekap')->assertRedirect('/login')
            ->assertSessionHasErrors(['account' => 'Akun Anda dinonaktifkan. Hubungi admin.']);
        $this->assertGuest();
        $this->assertSame('', session()->driver()->getHandler()->read($browser));

        $this->startGuestRequest();
        $this->withCookie(config('session.cookie'), $api)->withCredentials()->getJson('/presensi/status')
            ->assertUnauthorized()->assertJsonPath('message', 'Akun Anda dinonaktifkan. Hubungi admin.');
        $this->assertGuest();
        $this->assertSame('', session()->driver()->getHandler()->read($api));

        $this->startGuestRequest();
        $this->post('/login', ['username' => $employee->username, 'password' => 'password'])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_P05_admin_cannot_deactivate_demote_or_delete_own_account(): void
    {
        $admin = $this->admin();
        $this->admin();
        $this->actingAs($admin);
        $url = '/admin/pegawai/'.$admin->id;
        $message = 'Anda tidak dapat menonaktifkan, menurunkan peran, atau menghapus akun sendiri.';
        foreach ([['is_active' => false], ['role' => 'pegawai']] as $change) {
            $this->patchJson($url, $change)->assertUnprocessable()->assertJsonPath('errors.role.0', $message);
        }
        $this->deleteJson($url)->assertUnprocessable()->assertJsonPath('errors.role.0', $message);
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'admin', 'is_active' => true]);
    }

    public function test_P06_last_active_admin_cannot_be_demoted_or_disabled(): void
    {
        $admin = $this->admin();
        User::factory()->create(['role' => 'admin', 'is_active' => false]);
        $this->actingAs($admin);
        foreach ([['is_active' => false], ['role' => 'pegawai']] as $change) {
            $this->patchJson('/admin/pegawai/'.$admin->id, $change)->assertUnprocessable()
                ->assertJsonPath('errors.role.0', 'Minimal satu akun administrator harus tetap aktif.');
        }
        $this->deleteJson('/admin/pegawai/'.$admin->id)->assertUnprocessable()
            ->assertJsonPath('errors.role.0', 'Minimal satu akun administrator harus tetap aktif.');
        $this->assertSame(1, User::where('role', 'admin')->where('is_active', true)->count());
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'admin', 'is_active' => true]);
    }

    public function test_P07_rejects_deleting_a_unit_or_employee_type_in_use(): void
    {
        $unit = Unit::create(['name' => 'Program']);
        $type = EmployeeType::create(['name' => 'Kontrak']);
        $employee = User::factory()->create(['unit_id' => $unit->id, 'employee_type_id' => $type->id]);
        $this->actingAs($this->admin());
        foreach (['unit' => $unit, 'tipe-pegawai' => $type] as $catalog => $model) {
            $this->deleteJson('/admin/'.$catalog.'/'.$model->id)->assertUnprocessable()
                ->assertJsonPath('errors.record.0', 'Data masih dipakai oleh akun pengguna. Ubah data akun sebelum menghapusnya.');
            $this->assertModelExists($model);
        }
        $this->assertDatabaseHas('users', ['id' => $employee->id, 'unit_id' => $unit->id, 'employee_type_id' => $type->id]);
    }

    public function test_P08_rejects_duplicate_or_empty_catalog_names(): void
    {
        $this->actingAs($this->admin());
        foreach (['unit' => Unit::class, 'tipe-pegawai' => EmployeeType::class] as $catalog => $model) {
            $model::create(['name' => 'Sudah ada']);
            foreach (['Sudah ada', ''] as $name) {
                $this->postJson('/admin/'.$catalog, ['name' => $name])->assertUnprocessable()->assertJsonValidationErrors('name');
            }
            $this->assertSame(1, $model::count());
        }
    }

    public function test_P09_reference_descriptor_must_have_128_finite_numbers(): void
    {
        Storage::fake('local');
        $employee = User::factory()->create();
        $this->actingAs($this->admin());
        foreach (['"bukan array"', [0], array_fill(0, 129, 0), array_fill(0, 128, '0'), array_fill(0, 128, NAN), array_fill(0, 128, INF), array_fill(0, 128, -INF)] as $descriptor) {
            $this->post('/admin/pegawai/'.$employee->id.'/wajah', [
                'face_descriptor' => $descriptor,
                'reference_photo' => UploadedFile::fake()->image('foto.jpg'),
            ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('face_descriptor');
        }
        $this->assertNull($employee->fresh()->face_descriptor);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_O01_employee_is_denied_every_registered_admin_route_without_data_changes(): void
    {
        $this->actingAs(User::factory()->create(['must_change_password' => false]));
        $tables = ['users' => 'id', 'units' => 'id', 'employee_types' => 'id', 'offices' => 'id', 'office_ips' => 'id',
            'attendances' => 'id', 'settings' => 'key', 'wfh_locations' => 'id', 'office_wifi_outage_logs' => 'id'];
        $snapshot = fn () => array_map(fn ($table, $key) => DB::table($table)->orderBy($key)->get()->all(), array_keys($tables), array_values($tables));
        $requests = $this->adminRequests();
        $before = $snapshot();

        foreach ($requests as [$method, $url]) {
            $response = $this->json($method, $url, $this->accountFields('tidak-boleh-dibuat', 'pegawai'));
            $this->assertSame(403, $response->getStatusCode(), "$method $url");
            $this->assertEquals($before, $snapshot(), "$method $url");
        }
    }

    public function test_O02_guests_are_redirected_from_protected_routes(): void
    {
        foreach ($this->adminRequests() as [$method, $url]) {
            $this->call($method, $url)->assertRedirect('/login');
        }
        foreach (['/rekap', '/rekap/unduh', '/rekap/unduh-lengkap', '/presensi', '/ganti-password', '/profil', '/beranda', '/foto-referensi/1'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->post('/logout')->assertRedirect('/login');
        $this->post('/ganti-password')->assertRedirect('/login');
        $this->post('/presensi')->assertUnauthorized();
        $this->get('/presensi/status')->assertUnauthorized();
        $this->get('/')->assertRedirect('/presensi');
    }

    private function adminRequests(): array
    {
        $employee = User::factory()->create();
        $location = $employee->wfhLocations()->create(['name' => 'Rumah uji', 'latitude' => -6.3, 'longitude' => 106.8, 'valid_from' => today()]);
        $attendance = $employee->attendances()->create(['date' => today()]);
        $office = Office::create(['name' => 'Kantor uji', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 150]);
        $catalogs = [
            'unit' => Unit::create(['name' => 'Unit uji'])->id,
            'tipe-pegawai' => EmployeeType::create(['name' => 'Tipe uji'])->id,
            'kantor' => $office->id,
            'ip-kantor' => $office->ips()->create(['cidr' => '192.0.2.0/24', 'label' => 'Jaringan uji'])->id,
        ];
        $requests = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName() ?? '';
            if (! str_starts_with($name, 'admin.') && $name !== 'presensi.snapshot') {
                continue;
            }
            $required = array_flip($route->parameterNames());
            $targets = isset($required['catalog']) ? $catalogs : ['kantor' => $office->id];
            foreach ($targets as $catalog => $record) {
                $values = array_intersect_key([
                    'employee' => $employee->id, 'location' => $location->id, 'catalog' => $catalog, 'record' => $record,
                    'key' => 'jam_masuk', 'attendance' => $attendance->id, 'side' => 'in',
                ], $required);
                foreach ($route->methods() as $method) {
                    $requests[] = [$method, route($name, $values, false)];
                }
            }
        }

        $this->assertNotEmpty($requests);

        return $requests;
    }

    public function test_O03_employee_report_ignores_another_user_and_unit_filter(): void
    {
        $unit = Unit::create(['name' => 'Unit lain']);
        $employee = User::factory()->create(['name' => 'Pegawai Sendiri', 'must_change_password' => false]);
        $other = User::factory()->create(['name' => 'Pegawai Lain', 'unit_id' => $unit->id]);
        foreach ([$employee, $other] as $user) {
            $user->attendances()->create(['date' => now()->toDateString(), 'in_at' => now()]);
        }
        $this->actingAs($employee)->get('/rekap?'.http_build_query(['user_id' => $other->id, 'unit_id' => $unit->id]))
            ->assertOk()->assertSeeText('Pegawai Sendiri')->assertDontSeeText('Pegawai Lain')
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 1 && $rows->first()->user_id === $employee->id);
    }

    public function test_O04_employee_cannot_view_another_employees_snapshot(): void
    {
        Storage::fake('local');
        $other = User::factory()->create();
        $attendance = $other->attendances()->create(['date' => now()->toDateString(), 'in_photo_path' => 'attendance/foto.jpg']);
        Storage::disk('local')->put('attendance/foto.jpg', 'private');
        $this->actingAs(User::factory()->create(['must_change_password' => false]))
            ->get(route('presensi.snapshot', [$attendance, 'in']))->assertForbidden();
    }

    public function test_O05_employee_must_change_password_before_attendance_and_reports(): void
    {
        $this->actingAs(User::factory()->create(['must_change_password' => true]));
        foreach (['/presensi', '/rekap'] as $url) {
            $this->get($url)->assertRedirect('/ganti-password');
        }
    }

    public function test_O06_admin_form_rejects_a_request_without_csrf_token(): void
    {
        $this->actingAs($this->admin());
        $requests = $this->adminRequests();
        $this->app->instance('env', 'local');
        try {
            $this->withSession(['_token' => 'token-uji']);
            foreach ($requests as [$method, $url]) {
                if (! in_array($method, ['GET', 'HEAD'], true)) {
                    $response = $this->call($method, $url);
                    $this->assertSame(419, $response->getStatusCode(), "$method $url");
                }
            }
            $this->assertDatabaseMissing('units', ['name' => 'Tanpa token']);
            $this->post('/admin/unit', ['name' => 'Dengan token', '_token' => 'token-uji'])->assertRedirect('/admin/unit');
            $this->assertDatabaseHas('units', ['name' => 'Dengan token']);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_admin_can_list_create_change_reset_and_disable_other_admin_accounts(): void
    {
        $this->actingAs($this->admin());
        $employee = User::factory()->create(['name' => 'Pegawai contoh']);
        $this->post('/admin/pegawai', $this->accountFields('admin-baru', 'admin'))->assertRedirect('/admin/pegawai')->assertSessionHasNoErrors();
        $created = User::where('username', 'admin-baru')->sole();
        $this->assertSame('admin', $created->role);
        $this->assertTrue(Hash::check(User::DEFAULT_PASSWORD, $created->password));
        $this->get('/admin/pegawai')->assertOk()->assertSeeText('admin-baru')->assertSeeText('Pegawai contoh');

        $url = '/admin/pegawai/'.$created->id;
        $created->update(['password' => 'sudah-diganti', 'must_change_password' => false]);
        $this->post($url.'/reset-password')->assertRedirect('/admin/pegawai')->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check(User::DEFAULT_PASSWORD, $created->fresh()->password));
        $this->assertTrue($created->fresh()->must_change_password);
        $this->patch($url, ['is_active' => false])->assertRedirect('/admin/pegawai')->assertSessionHasNoErrors();
        $this->assertFalse($created->fresh()->is_active);
        $this->patch($url, ['role' => 'pegawai'])->assertRedirect('/admin/pegawai')->assertSessionHasNoErrors();
        $this->assertSame('pegawai', $created->fresh()->role);
        $this->patch('/admin/pegawai/'.$employee->id, ['role' => 'admin'])->assertRedirect('/admin/pegawai')->assertSessionHasNoErrors();
        $this->assertSame('admin', $employee->fresh()->role);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
    }

    private function accountFields(string $username = 'siti', string $role = 'pegawai'): array
    {
        return ['username' => $username, 'name' => 'Akun uji', 'role' => $role, 'is_active' => true];
    }

    private function loginSession(User $user): string
    {
        return $this->post('/login', ['username' => $user->username, 'password' => 'password'])->assertRedirect('/presensi')
            ->getCookie(config('session.cookie'))->getValue();
    }

    private function startGuestRequest(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->defaultCookies = [];
    }
}
