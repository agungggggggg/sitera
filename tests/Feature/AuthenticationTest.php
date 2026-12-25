<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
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

    public function test_single_active_session_logs_out_previous_session_on_new_login(): void
    {
        $role = Role::create(['code' => 'pelapor_daerah', 'name' => 'Pelapor Daerah']);
        $user = User::factory()->create([
            'role_id' => $role->id,
            'username' => 'singleuser',
            'email' => 'singleuser@example.test',
            'password' => Hash::make('ValidPassword99!'),
            'is_active' => true,
            'must_change_password' => false,
        ]);

        // Browser 1 logs in with remember me enabled
        $this->post('/login', [
            'login' => $user->email,
            'password' => 'ValidPassword99!',
            'remember' => '1',
        ])->assertRedirect('/dashboard');

        $user->refresh();
        $firstSessionId = $user->active_session_id;
        $firstRememberToken = $user->remember_token;
        $this->assertNotNull($firstSessionId);
        $this->assertNotNull($firstRememberToken);

        $this->get('/dashboard')->assertOk();

        // Simulate Browser 2 logging in with the same account (rotates active_session_id and remember_token)
        $user->forceFill([
            'active_session_id' => 'browser-2-session-id',
            'remember_token' => 'browser-2-remember-token',
        ])->save();
        Auth::forgetGuards();

        // Browser 1's next request must be logged out with a clear Indonesian notice
        $response = $this->get('/dashboard');
        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('login');
        $this->assertStringContainsString('perangkat atau browser lain', (string) session('errors')->first('login'));
        $this->assertGuest();
    }

    public function test_login_without_remember_clears_previous_remember_token(): void
    {
        $role = Role::create(['code' => 'pelapor_daerah', 'name' => 'Pelapor Daerah']);
        $user = User::factory()->create([
            'role_id' => $role->id,
            'username' => 'remrotate',
            'email' => 'remrotate@example.test',
            'password' => Hash::make('ValidPassword99!'),
            'remember_token' => 'old-browser-remember-token',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->post('/login', [
            'login' => $user->email,
            'password' => 'ValidPassword99!',
        ])->assertRedirect('/dashboard');

        $user->refresh();
        $this->assertNull($user->remember_token);
        $this->assertNotNull($user->active_session_id);
    }

    public function test_single_active_session_returns_401_json_on_notification_poll_when_superseded(): void
    {
        $role = Role::create(['code' => 'pelapor_daerah', 'name' => 'Pelapor Daerah']);
        $user = User::factory()->create([
            'role_id' => $role->id,
            'email' => 'pollkick@example.test',
            'password' => Hash::make('ValidPassword99!'),
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->post('/login', [
            'login' => $user->email,
            'password' => 'ValidPassword99!',
        ])->assertRedirect('/dashboard');

        $user->refresh();
        $user->forceFill(['active_session_id' => 'other-browser-session-id'])->save();
        Auth::forgetGuards();

        $response = $this->getJson('/notifikasi/poll');
        $response->assertStatus(401)
            ->assertJson([
                'session_replaced' => true,
            ]);
        $this->assertStringContainsString(
            'reason=session_replaced',
            (string) $response->json('redirect_url')
        );
        $this->assertGuest();
    }

    public function test_login_page_displays_session_replaced_notice_from_query_param(): void
    {
        $this->get('/login?reason=session_replaced')
            ->assertOk()
            ->assertSee('Sesi Anda telah berakhir karena akun ini masuk di perangkat atau browser lain.');
    }

    public function test_login_page_renders_customer_help_button_and_contact_modal(): void
    {
        config()->set('sitera.support_contact', '0812-1111-2222');

        $this->get('/login')
            ->assertOk()
            ->assertSee('customer-help-trigger', false)
            ->assertSee('PUSAT BANTUAN')
            ->assertSee('Kontak Pelapor')
            ->assertSee('0812-1111-2222');
    }

    public function test_authenticated_role_dashboards_render_customer_help_widget(): void
    {
        config()->set('sitera.support_contact', '0812-9999-8888');

        $roles = [
            'pelapor_daerah' => 'Pelapor Daerah',
            'verifikator_pusat' => 'Verifikator Pusat',
            'pimpinan_kementan' => 'Pimpinan Kementan',
            'super_admin' => 'Super Admin',
        ];

        $admin = null;
        foreach ($roles as $code => $name) {
            $role = Role::create(['code' => $code, 'name' => $name]);
            $user = User::factory()->create(['role_id' => $role->id]);
            if ($code === 'super_admin') {
                $admin = $user;
            }

            $this->actingAs($user)
                ->get('/dashboard')
                ->assertOk()
                ->assertSee('sitera-help-trigger', false)
                ->assertSee('PUSAT BANTUAN')
                ->assertSee('Kontak Pelapor')
                ->assertSee('0812-9999-8888');
        }

        $this->actingAs($admin)
            ->get('/admin-only')
            ->assertOk()
            ->assertSee('sitera-help-trigger', false)
            ->assertSee('0812-9999-8888');
    }

    public function test_login_ignores_intended_url_belonging_to_another_role(): void
    {
        $verifierRole = Role::create(['code' => 'verifikator_pusat', 'name' => 'Verifikator Pusat']);
        $reporterRole = Role::create(['code' => 'pelapor_daerah', 'name' => 'Pelapor Daerah']);
        $verifier = User::factory()->create([
            'role_id' => $verifierRole->id,
            'email' => 'verif-intended@example.test',
            'password' => Hash::make('ValidPassword99!'),
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $reporter = User::factory()->create([
            'role_id' => $reporterRole->id,
            'email' => 'pelapor-intended@example.test',
            'password' => Hash::make('ValidPassword99!'),
            'is_active' => true,
            'must_change_password' => false,
        ]);

        // Verifier logging in after Reporter's /laporan URL was saved in session must go to /dashboard, not 403
        $this->withSession(['url.intended' => url('/laporan')])
            ->post('/login', [
                'login' => $verifier->email,
                'password' => 'ValidPassword99!',
            ])
            ->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();

        $this->post('/logout');

        // Reporter logging in with /admin-only intended URL must go to /dashboard, not 403
        $this->withSession(['url.intended' => url('/admin-only')])
            ->post('/login', [
                'login' => $reporter->email,
                'password' => 'ValidPassword99!',
            ])
            ->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();
    }

    public function test_login_preserves_intended_url_when_allowed_for_users_role(): void
    {
        $reporterRole = Role::create(['code' => 'pelapor_daerah', 'name' => 'Pelapor Daerah']);
        $reporter = User::factory()->create([
            'role_id' => $reporterRole->id,
            'email' => 'pelapor-allowed@example.test',
            'password' => Hash::make('ValidPassword99!'),
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->withSession(['url.intended' => url('/laporan')])
            ->post('/login', [
                'login' => $reporter->email,
                'password' => 'ValidPassword99!',
            ])
            ->assertRedirect(url('/laporan'));
    }

    public function test_login_ignores_polling_intended_url(): void
    {
        $verifierRole = Role::create(['code' => 'verifikator_pusat', 'name' => 'Verifikator Pusat']);
        $verifier = User::factory()->create([
            'role_id' => $verifierRole->id,
            'email' => 'verif-poll@example.test',
            'password' => Hash::make('ValidPassword99!'),
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->withSession(['url.intended' => url('/notifikasi/poll')])
            ->post('/login', [
                'login' => $verifier->email,
                'password' => 'ValidPassword99!',
            ])
            ->assertRedirect('/dashboard');
    }
}
