<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_phase7b_bcrypt_limit_is_measured_in_bytes(): void
    {
        $employee = User::factory()->create();
        $long = str_repeat('é', 37);
        $this->postJson('/login', ['username' => $employee->username, 'password' => $long])
            ->assertUnprocessable();
        $this->actingAs($employee)->postJson('/ganti-password', [
            'password' => $long, 'password_confirmation' => $long,
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $limit = str_repeat('é', 36);
        $this->post('/ganti-password', ['password' => $limit, 'password_confirmation' => $limit])
            ->assertRedirect('/presensi');
        $this->assertTrue(Hash::check($limit, $employee->fresh()->password));
    }

    public function test_A01_login_password_change_and_landing_follow_the_account_role(): void
    {
        foreach (['admin' => '/rekap', 'pegawai' => '/presensi'] as $role => $destination) {
            $user = User::factory()->create(['role' => $role, 'must_change_password' => false]);
            $otherPage = $role === 'admin' ? '/presensi' : '/rekap';

            $this->get($otherPage)->assertRedirect('/login');
            $this->post('/login', ['username' => $user->username, 'password' => 'password'])->assertRedirect($destination);
            $this->get('/')->assertRedirect($destination);
            $this->post('/logout')->assertRedirect('/login');

            $user->update(['password' => User::DEFAULT_PASSWORD, 'must_change_password' => true]);
            $this->post('/login', ['username' => $user->username, 'password' => User::DEFAULT_PASSWORD])
                ->assertRedirect('/ganti-password');
            $this->post('/ganti-password', ['password' => 'sandi-baru', 'password_confirmation' => 'sandi-baru'])
                ->assertRedirect($destination);
            $this->post('/logout')->assertRedirect('/login');
        }
    }

    public function test_login_forces_password_change_then_allows_access_and_logout(): void
    {
        $this->seed();
        $admin = User::where('username', 'admin')->sole();
        $this->get('/rekap')->assertRedirect('/login');
        $this->post('/login', ['username' => 'ADMIN', 'password' => User::DEFAULT_PASSWORD])
            ->assertRedirect('/ganti-password');
        $this->assertAuthenticatedAs($admin);
        $this->get('/admin/pegawai')->assertRedirect('/ganti-password');
        $this->get('/presensi/status')->assertForbidden();
        $this->get('/ganti-password')->assertOk();

        $this->post('/ganti-password', ['password' => '12345678', 'password_confirmation' => '12345678'])
            ->assertSessionHasErrors('password');
        $this->post('/ganti-password', ['password' => 'sandi-baru', 'password_confirmation' => 'berbeda'])
            ->assertSessionHasErrors('password');
        $this->post('/ganti-password', ['password' => 'pendek', 'password_confirmation' => 'pendek'])
            ->assertSessionHasErrors('password');
        $this->post('/ganti-password', ['password' => 'sandi-baru', 'password_confirmation' => 'sandi-baru'])
            ->assertRedirect('/rekap');
        $this->assertFalse($admin->fresh()->must_change_password);
        $this->assertTrue(Hash::check('sandi-baru', $admin->fresh()->password));
        $this->get('/admin/pegawai')->assertOk();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_five_failed_attempts_lock_the_username_and_server_ip_for_60_seconds(): void
    {
        $employee = User::factory()->create(['username' => 'siti', 'must_change_password' => false]);
        $other = User::factory()->create(['username' => 'dina', 'must_change_password' => false]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.4']);

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->postJson('/login', ['username' => 'siti', 'password' => 'salah'])->assertUnprocessable();
        }

        $this->travel(30)->seconds();
        $this->postJson('/login', ['username' => 'siti', 'password' => 'salah'])->assertUnprocessable();
        $this->withHeader('X-Forwarded-For', '192.0.2.99')
            ->postJson('/login', ['username' => $employee->username, 'password' => 'password'])
            ->assertTooManyRequests()->assertHeader('Retry-After', '60');

        $this->post('/login', ['username' => $other->username, 'password' => 'password'])->assertRedirect('/presensi');
        $this->post('/logout');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.5'])
            ->post('/login', ['username' => $employee->username, 'password' => 'password'])->assertRedirect('/presensi');
        $this->post('/logout');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.4']);
        $this->travel(59)->seconds();
        $this->postJson('/login', ['username' => 'siti', 'password' => 'password'])->assertTooManyRequests();
        $this->travel(1)->seconds();
        $this->post('/login', ['username' => 'siti', 'password' => 'password'])->assertRedirect('/presensi');
    }

    public function test_inactive_account_cannot_log_in(): void
    {
        $employee = User::factory()->create(['is_active' => false]);
        $this->post('/login', ['username' => $employee->username, 'password' => 'password'])
            ->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_reset_password_invalidates_an_existing_session(): void
    {
        $employee = User::factory()->create(['must_change_password' => false]);
        $this->post('/login', ['username' => $employee->username, 'password' => 'password'])->assertRedirect('/presensi');
        $employee->update(['password' => User::DEFAULT_PASSWORD, 'must_change_password' => true]);
        app('auth')->forgetGuards();

        $this->get('/ganti-password')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login', ['username' => $employee->username, 'password' => User::DEFAULT_PASSWORD])
            ->assertRedirect('/ganti-password');
    }
}
