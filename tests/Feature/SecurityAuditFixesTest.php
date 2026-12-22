<?php

namespace Tests\Feature;

use App\Models\CpclRecord;
use App\Models\Report;
use App\Models\Role;
use App\Models\User;
use App\Services\ReportCsvExporter;
use App\Services\ReportXlsxExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_creation_rejects_case_insensitive_duplicate_email_and_region(): void
    {
        $admin = $this->userWithRole('super_admin');
        $reporterRole = Role::firstOrCreate(['code' => 'pelapor_daerah'], ['name' => 'Pelapor Daerah']);

        User::factory()->create([
            'role_id' => $reporterRole->id,
            'email' => 'pelapor.jabar@example.test',
            'provinsi' => 'Jawa Barat',
            'kabupaten' => 'Subang',
        ]);

        $this->actingAs($admin)->post('/admin/users', [
            'email' => 'PELAPOR.JABAR@EXAMPLE.TEST',
            'role' => 'pelapor_daerah',
            'provinsi' => 'Jawa Barat',
            'kabupaten' => 'Bandung',
        ])->assertSessionHasErrors('email');

        $this->actingAs($admin)->post('/admin/users', [
            'email' => 'baru.subang@example.test',
            'role' => 'pelapor_daerah',
            'provinsi' => 'jawa barat',
            'kabupaten' => 'kab. subang',
        ])->assertSessionHasErrors('kabupaten');
    }

    public function test_cpcl_creation_normalizes_regions_and_rejects_case_insensitive_duplicates(): void
    {
        $admin = $this->userWithRole('super_admin');

        $this->actingAs($admin)->post('/admin/cpcl', [
            'nama_di' => 'DI Cipunagara',
            'provinsi' => 'jawa barat',
            'kabupaten' => 'Kab. Subang',
            'kecamatan' => 'Pamanukan',
            'desa' => 'Mulyasari',
            'kel_tani' => 'P3A Tirta Jaya',
        ])->assertRedirect(route('admin.index', ['view' => 'cpcl']));

        $this->assertDatabaseHas('cpcl_records', [
            'provinsi' => 'Jawa Barat',
            'kabupaten' => 'Subang',
            'kel_tani' => 'P3A Tirta Jaya',
        ]);

        $this->actingAs($admin)->post('/admin/cpcl', [
            'nama_di' => 'DI Cipunagara',
            'provinsi' => 'JAWA BARAT',
            'kabupaten' => 'subang',
            'kecamatan' => 'pamanukan',
            'desa' => 'mulyasari',
            'kel_tani' => 'p3a tirta jaya',
        ])->assertSessionHasErrors('kel_tani');
    }

    public function test_admin_accounts_view_does_not_emit_inline_onsubmit_xss_for_pic_contact(): void
    {
        $admin = $this->userWithRole('super_admin');
        $reporterRole = Role::firstOrCreate(['code' => 'pelapor_daerah'], ['name' => 'Pelapor Daerah']);

        User::factory()->create([
            'role_id' => $reporterRole->id,
            'contact' => "');alert(1);//",
            'must_change_password' => false,
            'pic_verified_at' => null,
            'provinsi' => 'Jawa Barat',
            'kabupaten' => 'Subang',
        ]);

        $response = $this->actingAs($admin)->get('/admin-only?view=accounts');
        $response->assertOk();
        $response->assertSee('data-verify-pic-form', false);
        $response->assertDontSee("onsubmit='return confirm(", false);
    }

    public function test_logout_and_password_reset_revoke_sessions_with_non_null_token(): void
    {
        $admin = $this->userWithRole('super_admin');
        $user = $this->userWithRole('pelapor_daerah', [
            'password' => Hash::make('SecretPass123!'),
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->post('/login', ['login' => $user->email, 'password' => 'SecretPass123!'])
            ->assertRedirect('/dashboard');

        $user->refresh();
        $this->assertNotNull($user->active_session_id);

        $this->post('/logout')->assertRedirect('/login');
        $user->refresh();
        $this->assertStringStartsWith('revoked-', (string) $user->active_session_id);

        $this->actingAs($admin)->post('/admin/users/'.$user->id.'/reset-password')
            ->assertRedirect('/admin-only?view=accounts');
        $user->refresh();
        $this->assertStringStartsWith('revoked-', (string) $user->active_session_id);
        $this->assertNull($user->remember_token);
    }

    public function test_legacy_report_routes_reject_cpcl_package_reports(): void
    {
        Storage::fake('local');
        $reporter = $this->userWithRole('pelapor_daerah', [
            'provinsi' => 'Jawa Barat',
            'kabupaten' => 'Subang',
        ]);
        $cpcl = CpclRecord::create([
            'nama_di' => 'DI Paket',
            'provinsi' => 'Jawa Barat',
            'kabupaten' => 'Subang',
            'kecamatan' => 'Pamanukan',
            'desa' => 'Mulyasari',
            'kel_tani' => 'P3A Paket',
        ]);
        $packageReport = Report::create([
            'user_id' => $reporter->id,
            'cpcl_id' => $cpcl->id,
            'nomor_tiket' => 'LP-20261222-0001',
            'status' => 'DRAF',
            'versi' => 1,
            'tanggal_kejadian' => '2026-12-22',
            'provinsi' => 'Jawa Barat',
            'kabupaten' => 'Subang',
            'jenis_kerusakan' => 'Paket CPCL',
            'deskripsi' => 'Paket CPCL',
            'sumber_isian' => 'MANUAL',
        ]);

        $this->actingAs($reporter)->get('/laporan/'.$packageReport->id.'/edit')->assertNotFound();
        $this->actingAs($reporter)->post('/laporan/'.$packageReport->id.'/lampiran', [
            'file' => UploadedFile::fake()->create('test.pdf', 10, 'application/pdf'),
        ])->assertNotFound();
    }

    public function test_csv_and_xlsx_exporters_sanitize_formulas_and_control_characters(): void
    {
        $reporter = $this->userWithRole('pelapor_daerah', ['name' => "=CMD|'/C calc'!A0"]);
        $report = Report::create([
            'user_id' => $reporter->id,
            'nomor_tiket' => 'LP-20261222-0002',
            'status' => 'TERKIRIM',
            'tanggal_kejadian' => '2026-12-22',
            'provinsi' => 'Jawa Barat',
            'kabupaten' => 'Subang',
            'jenis_kerusakan' => 'Saluran Primer',
            'deskripsi' => "+1+1\x01\x02",
            'sumber_isian' => 'MANUAL',
            'dikirim_pada' => now(),
        ]);

        $row = app(ReportCsvExporter::class)->formatRow($report->load('user'));
        $this->assertSame("'=CMD|'/C calc'!A0", $row[3]);
        $this->assertStringStartsWith("'+1+1", (string) $row[7]);

        $xlsxBinary = app(ReportXlsxExporter::class)->export(collect([$report]));
        $this->assertNotSame('', $xlsxBinary);
    }

    public function test_export_pdf_overflow_ignores_external_referer_open_redirect(): void
    {
        $verifier = $this->userWithRole('verifikator_pusat');
        $reporter = $this->userWithRole('pelapor_daerah');

        for ($i = 1; $i <= 1001; $i++) {
            Report::create([
                'user_id' => $reporter->id,
                'nomor_tiket' => sprintf('LP-20261222-%04d', $i),
                'status' => 'TERKIRIM',
                'tanggal_kejadian' => '2026-12-22',
                'provinsi' => 'Jawa Barat',
                'kabupaten' => 'Subang',
                'jenis_kerusakan' => 'Saluran Primer',
                'deskripsi' => 'Laporan '.$i,
                'sumber_isian' => 'MANUAL',
                'dikirim_pada' => now(),
            ]);
        }

        $response = $this->actingAs($verifier)
            ->withHeader('Referer', 'https://evil.example/phish')
            ->get('/ekspor?format=pdf');

        $response->assertRedirect(route('exports.csv'));
    }

    public function test_admin_dashboard_handles_unknown_cakupan_and_cpcl_selection_escapes_like_wildcards(): void
    {
        $admin = $this->userWithRole('super_admin');
        $reporter = $this->userWithRole('pelapor_daerah', [
            'provinsi' => 'Jawa Barat',
            'kabupaten' => 'Subang',
        ]);

        CpclRecord::create([
            'nama_di' => 'DI Normal',
            'provinsi' => 'Jawa Barat',
            'kabupaten' => 'Subang',
            'kecamatan' => 'Pamanukan',
            'desa' => 'Mulyasari',
            'kel_tani' => 'P3A Normal',
        ]);

        $this->actingAs($admin)->get('/dashboard?cakupan=invalid_scope_value')->assertOk();

        $this->actingAs($reporter)->get('/laporan/buat?q=%25')
            ->assertOk()
            ->assertDontSee('DI Normal');
    }

    private function userWithRole(string $code, array $attributes = []): User
    {
        $role = Role::firstOrCreate(['code' => $code], ['name' => ucfirst(str_replace('_', ' ', $code))]);

        return User::factory()->create(array_merge(['role_id' => $role->id], $attributes));
    }
}
