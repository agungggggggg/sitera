<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_with_valid_credentials(): void
    {
        $role = Role::create(['code' => 'pelapor_daerah', 'name' => 'Pelapor Daerah']);
        $user = User::factory()->create([
            'role_id' => $role->id,
            'email' => 'pelapor@example.test',
            'password' => Hash::make('secret-password'),
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'secret-password',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        User::factory()->create(['email' => 'pelapor@example.test']);

        $response = $this->from('/login')->post('/login', [
            'email' => 'pelapor@example.test',
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_role_middleware_denies_wrong_role(): void
    {
        $role = Role::create(['code' => 'pelapor_daerah', 'name' => 'Pelapor Daerah']);
        $user = User::factory()->create(['role_id' => $role->id]);

        $response = $this->actingAs($user)->get('/admin-only');

        $response->assertForbidden();
    }

    public function test_role_middleware_allows_matching_role(): void
    {
        $role = Role::create(['code' => 'super_admin', 'name' => 'Super Admin']);
        $user = User::factory()->create(['role_id' => $role->id]);

        $response = $this->actingAs($user)->get('/admin-only');

        $response->assertOk()->assertSee('Super Admin');
    }

    public function test_post_login_while_authenticated_as_reporter_switches_cleanly_to_admin(): void
    {
        $reporterRole = Role::create(['code' => 'pelapor_daerah', 'name' => 'Pelapor Daerah']);
        $adminRole = Role::create(['code' => 'super_admin', 'name' => 'Super Admin']);
        $reporter = User::factory()->create([
            'role_id' => $reporterRole->id,
            'email' => 'pelapor-switch@example.test',
            'password' => Hash::make('reporter-pass-123'),
        ]);
        $admin = User::factory()->create([
            'role_id' => $adminRole->id,
            'email' => 'admin-switch@example.test',
            'password' => Hash::make('admin-pass-123'),
        ]);

        $response = $this->actingAs($reporter)->post('/login', [
            'login' => $admin->email,
            'password' => 'admin-pass-123',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($admin);
        $this->get('/dashboard')->assertOk()->assertViewIs('admin.dashboard');
    }

    public function test_failed_post_login_while_authenticated_does_not_switch_or_drop_session(): void
    {
        $reporterRole = Role::create(['code' => 'pelapor_daerah', 'name' => 'Pelapor Daerah']);
        $adminRole = Role::create(['code' => 'super_admin', 'name' => 'Super Admin']);
        $reporter = User::factory()->create([
            'role_id' => $reporterRole->id,
            'email' => 'pelapor-keep@example.test',
            'password' => Hash::make('reporter-pass-123'),
        ]);
        $admin = User::factory()->create([
            'role_id' => $adminRole->id,
            'email' => 'admin-fail@example.test',
            'password' => Hash::make('admin-pass-123'),
        ]);

        $response = $this->actingAs($reporter)->from('/login')->post('/login', [
            'login' => $admin->email,
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors('login');
        $this->assertAuthenticatedAs($reporter);
    }

    public function test_login_and_dashboard_responses_prevent_browser_bfcache(): void
    {
        $adminRole = Role::create(['code' => 'super_admin', 'name' => 'Super Admin']);
        $admin = User::factory()->create(['role_id' => $adminRole->id]);

        $loginResponse = $this->get('/login');
        $loginResponse->assertOk();
        $this->assertStringContainsString('no-store', (string) $loginResponse->headers->get('Cache-Control'));

        $dashboardResponse = $this->actingAs($admin)->get('/dashboard');
        $dashboardResponse->assertOk();
        $this->assertStringContainsString('no-store', (string) $dashboardResponse->headers->get('Cache-Control'));
    }

    public function test_get_logout_redirects_cleanly_without_logging_out_user(): void
    {
        $this->get('/logout')->assertRedirect('/login');

        $role = Role::create(['code' => 'pelapor_daerah', 'name' => 'Pelapor Daerah']);
        $user = User::factory()->create(['role_id' => $role->id]);

        $this->actingAs($user)->get('/logout')->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_five_failed_logins_via_username_also_lock_out_login_via_email(): void
    {
        $role = Role::create(['code' => 'pelapor_daerah', 'name' => 'Pelapor Daerah']);
        $user = User::factory()->create([
            'role_id' => $role->id,
            'username' => 'locktarget',
            'email' => 'locktarget@example.test',
            'password' => Hash::make('ValidPassword99!'),
            'is_active' => true,
            'must_change_password' => false,
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->from('/login')->post('/login', [
                'login' => 'locktarget',
                'password' => 'wrong-password',
            ]);
        }

        // Now even the correct password via email must be blocked by the user-level lockout
        $response = $this->from('/login')->post('/login', [
            'login' => $user->email,
            'password' => 'ValidPassword99!',
        ]);

        $response->assertSessionHasErrors('login');
        $this->assertStringContainsString('terkunci sementara', (string) session('errors')->first('login'));
        $this->assertGuest();
    }
}
