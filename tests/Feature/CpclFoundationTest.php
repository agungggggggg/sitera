<?php

namespace Tests\Feature;

use App\Models\CpclRecord;
use App\Models\Report;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CpclFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_add_cpcl_and_it_is_persisted(): void
    {
        $admin = $this->userWithRole('super_admin');

        $this->actingAs($admin)->post('/admin/cpcl', $this->cpclData())
            ->assertRedirect(route('admin.index', ['view' => 'cpcl']))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('cpcl_records', [
            'nama_di' => 'DI Contoh Barat',
            'kel_tani' => 'P3A Tirta Contoh',
            'kabupaten' => 'Subang',
        ]);
    }

    public function test_admin_workspace_renders_manual_cpcl_form_with_csrf_token_and_correct_action(): void
    {
        $admin = $this->userWithRole('super_admin');

        $response = $this->actingAs($admin)->get('/admin-only?view=cpcl');

        $response->assertOk();
        $response->assertSee('action="'.route('admin.cpcl.store').'"', false);
        $response->assertSee('class="cpcl-admin-form"', false);
        $response->assertSee('name="_token"', false);

        $this->actingAs($admin)->post(route('admin.cpcl.store'), [
            'nama_di' => 'DI Saluran Baru',
            'provinsi' => 'Jawa Barat',
            'kabupaten' => 'Subang',
            'kecamatan' => 'Pamanukan',
            'desa' => 'Mulyasari',
            'kel_tani' => 'P3A Makmur Bersama',
        ])
            ->assertRedirect(route('admin.index', ['view' => 'cpcl']))
            ->assertSessionHas('status', 'Data CPCL berhasil ditambahkan.');

        $this->assertDatabaseHas('cpcl_records', [
            'nama_di' => 'DI Saluran Baru',
            'kel_tani' => 'P3A Makmur Bersama',
        ]);
    }

    public function test_duplicate_cpcl_identity_is_rejected(): void
    {
        $admin = $this->userWithRole('super_admin');
        $this->actingAs($admin)->post('/admin/cpcl', $this->cpclData())->assertRedirect(route('admin.index', ['view' => 'cpcl']));

        $this->actingAs($admin)->post('/admin/cpcl', $this->cpclData())
            ->assertSessionHasErrors('kel_tani');

        $this->assertDatabaseCount('cpcl_records', 1);
    }

    public function test_report_can_reference_cpcl_record(): void
    {
        $role = Role::firstOrCreate(['code' => 'pelapor_daerah'], ['name' => 'Pelapor Daerah']);
        $user = User::factory()->create(['role_id' => $role->id]);
        $cpcl = CpclRecord::create($this->cpclData());
        $report = Report::create([
            'user_id' => $user->id,
            'cpcl_id' => $cpcl->id,
            'nomor_tiket' => 'LP-20261101-9881',
            'status' => 'DRAF',
            'tanggal_kejadian' => '2026-10-30',
            'provinsi' => 'Jawa Barat',
            'kabupaten' => 'Subang',
            'jenis_kerusakan' => 'Saluran Sekunder',
            'deskripsi' => 'Laporan berbasis CPCL.',
            'sumber_isian' => 'MANUAL',
        ]);

        $this->assertSame($cpcl->id, $report->cpclRecord->id);
    }

    public function test_super_admin_can_delete_unused_cpcl_record_and_records_audit(): void
    {
        $admin = $this->userWithRole('super_admin');
        $cpcl = CpclRecord::create($this->cpclData());

        $this->actingAs($admin)->delete(route('admin.cpcl.destroy', $cpcl))
            ->assertRedirect(route('admin.index', ['view' => 'cpcl']))
            ->assertSessionHas('status', 'Data CPCL berhasil dihapus.');

        $this->assertDatabaseMissing('cpcl_records', ['id' => $cpcl->id]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'cpcl.deleted',
            'result' => 'success',
            'subject_type' => 'cpcl',
            'subject_id' => (string) $cpcl->id,
        ]);
    }

    public function test_cpcl_record_with_existing_reports_cannot_be_deleted(): void
    {
        $admin = $this->userWithRole('super_admin');
        $reporterRole = Role::firstOrCreate(['code' => 'pelapor_daerah'], ['name' => 'Pelapor Daerah']);
        $reporter = User::factory()->create(['role_id' => $reporterRole->id]);
        $cpcl = CpclRecord::create($this->cpclData());
        Report::create([
            'user_id' => $reporter->id,
            'cpcl_id' => $cpcl->id,
            'nomor_tiket' => 'LP-20261101-9882',
            'status' => 'DRAF',
            'tanggal_kejadian' => '2026-10-30',
            'provinsi' => 'Jawa Barat',
            'kabupaten' => 'Subang',
            'jenis_kerusakan' => 'Paket CPCL',
            'deskripsi' => 'Laporan terhubung ke CPCL.',
            'sumber_isian' => 'MANUAL',
        ]);

        $this->actingAs($admin)->from(route('admin.index', ['view' => 'cpcl']))
            ->delete(route('admin.cpcl.destroy', $cpcl))
            ->assertRedirect(route('admin.index', ['view' => 'cpcl']))
            ->assertSessionHasErrors('cpcl');

        $this->assertDatabaseHas('cpcl_records', ['id' => $cpcl->id]);
    }

    public function test_non_super_admin_cannot_delete_cpcl_record(): void
    {
        $reporter = $this->userWithRole('pelapor_daerah');
        $cpcl = CpclRecord::create($this->cpclData());

        $this->actingAs($reporter)->delete(route('admin.cpcl.destroy', $cpcl))
            ->assertForbidden();

        $this->assertDatabaseHas('cpcl_records', ['id' => $cpcl->id]);
    }

    private function cpclData(): array
    {
        return [
            'no' => '1',
            'nama_di' => 'DI Contoh Barat',
            'kewenangan' => 'Kabupaten/Kota',
            'keterangan' => 'Data sumber',
            'provinsi' => 'Jawa Barat',
            'kabupaten' => 'Subang',
            'kecamatan' => 'Pamanukan',
            'desa' => 'Mulyasari',
            'kel_tani' => 'P3A Tirta Contoh',
            'nama_ketua' => 'Nama Ketua',
            'realisasi' => '1',
            'luas_ha' => '25.0',
            'x' => '107.1234',
            'y' => '-6.1234',
        ];
    }

    private function userWithRole(string $code): User
    {
        $role = Role::firstOrCreate(['code' => $code], ['name' => $code]);

        return User::factory()->create(['role_id' => $role->id]);
    }
}
