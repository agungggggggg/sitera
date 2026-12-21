<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateSuperAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_creates_active_super_admin_who_can_login_and_access_admin_panel(): void
    {
        $password = 'SuperAman!2026';

        $this->artisan('sitera:create-admin', [
            '--email' => 'Admin.Pusat@sitera.test',
            '--name' => 'Admin Pusat SITERA',
            '--password' => $password,
        ])
            ->doesntExpectOutputToContain($password)
            ->expectsOutputToContain('Akun Super Admin berhasil dibuat: Admin Pusat SITERA (username: admin.pusat, email: admin.pusat@sitera.test).')
            ->assertSuccessful();

        $user = User::query()->where('email', 'admin.pusat@sitera.test')->first();
        $this->assertNotNull($user);
        $this->assertSame('admin.pusat', $user->username);
        $this->assertSame('super_admin', $user->role?->code);
        $this->assertTrue($user->is_active);
        $this->assertFalse($user->must_change_password);

        $this->post('/login', [
            'login' => 'admin.pusat',
            'password' => $password,
        ])->assertRedirect('/dashboard');

        $this->get('/admin-only')->assertOk()->assertSee('Super Admin');
    }

    public function test_command_rejects_short_password_and_duplicate_email(): void
    {
        $this->artisan('sitera:create-admin', [
            '--email' => 'pendek@sitera.test',
            '--name' => 'Admin Pendek',
            '--password' => 'pendek12',
        ])
            ->expectsOutputToContain('minimal 10 karakter')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'pendek@sitera.test']);

        $role = Role::create(['code' => 'super_admin', 'name' => 'Super Admin']);
        User::factory()->create([
            'role_id' => $role->id,
            'email' => 'duplikat@sitera.test',
            'username' => 'duplikat',
        ]);

        $this->artisan('sitera:create-admin', [
            '--email' => 'DUPLIKAT@sitera.test',
            '--username' => 'duplikat-lain',
            '--name' => 'Admin Duplikat',
            '--password' => 'PasswordKuat123!',
        ])
            ->expectsOutputToContain('sudah terdaftar')
            ->assertFailed();
    }

    public function test_spoofed_x_forwarded_for_header_is_not_trusted_by_default(): void
    {
        config()->set('trustedproxy.proxies', null);

        $this->withHeaders(['X-Forwarded-For' => '203.0.113.99'])
            ->get('/login')
            ->assertOk();

        $this->assertNotSame('203.0.113.99', request()->ip());
    }
}
