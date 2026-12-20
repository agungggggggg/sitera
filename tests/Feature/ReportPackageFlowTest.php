<?php

namespace Tests\Feature;

use App\Models\CpclRecord;
use App\Models\Report;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportPackageFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_reporter_can_create_cpcl_package_and_upload_three_required_document_categories(): void
    {
        Storage::fake('local');
        $reporter = $this->reporter();
        $cpcl = $this->cpcl('Jawa Barat', 'Subang');

        $this->actingAs($reporter)->post(route('reports.package.store', $cpcl), [
            '_action' => 'draft',
            'bast' => UploadedFile::fake()->createWithContent('bast.pdf', "%PDF-1.4\nBukti BAST"),
            'lpj' => UploadedFile::fake()->createWithContent('lpj.pdf', "%PDF-1.4\nBukti LPJ"),
            'dokumentasi' => UploadedFile::fake()->createWithContent('dokumentasi.pptx', $this->minimalPptxBytes()),
        ])->assertRedirect('/laporan');

        $report = Report::query()->where('user_id', $reporter->id)->firstOrFail();
        $this->assertSame($cpcl->id, $report->cpcl_id);
        $this->assertDatabaseCount('report_attachments', 3);
        $this->assertDatabaseHas('report_attachments', ['report_id' => $report->id, 'kategori' => 'BAST']);
        $this->assertDatabaseHas('report_attachments', ['report_id' => $report->id, 'kategori' => 'LPJ']);
        $this->assertDatabaseHas('report_attachments', ['report_id' => $report->id, 'kategori' => 'DOKUMENTASI']);
    }

    public function test_reporter_cannot_select_cpcl_outside_assigned_region(): void
    {
        $reporter = $this->reporter();
        $otherRegionCpcl = $this->cpcl('Jawa Barat', 'Indramayu');

        $this->actingAs($reporter)->get(route('reports.package.create', $otherRegionCpcl))->assertNotFound();
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_draft_package_can_be_saved_without_all_documents_but_cannot_be_submitted(): void
    {
        $reporter = $this->reporter();
        $cpcl = $this->cpcl('Jawa Barat', 'Subang');

        $this->actingAs($reporter)->post(route('reports.package.store', $cpcl), [
            '_action' => 'draft',
            'bast' => UploadedFile::fake()->createWithContent('bast.pdf', "%PDF-1.4\nBAST"),
        ])->assertRedirect('/laporan');

        $report = Report::query()->where('user_id', $reporter->id)->firstOrFail();
        $this->actingAs($reporter)->post(route('reports.submit', $report))->assertStatus(422);
        $this->assertSame('DRAF', $report->fresh()->status);
    }

    public function test_reporter_can_submit_complete_package_directly_from_initial_cpcl_form(): void
    {
        Storage::fake('local');
        $reporter = $this->reporter();
        $cpcl = $this->cpcl('Jawa Barat', 'Subang');

        $this->actingAs($reporter)->post(route('reports.package.store', $cpcl), [
            '_action' => 'submit',
            'bast' => UploadedFile::fake()->createWithContent('bast.pdf', "%PDF-1.4\nBukti BAST"),
            'lpj' => UploadedFile::fake()->createWithContent('lpj.pdf', "%PDF-1.4\nBukti LPJ"),
            'dokumentasi' => UploadedFile::fake()->createWithContent('dokumentasi.pptx', $this->minimalPptxBytes()),
        ])->assertRedirect('/laporan');

        $report = Report::query()->where('user_id', $reporter->id)->firstOrFail();
        $this->assertSame('TERKIRIM', $report->fresh()->status);
        $this->assertNotNull($report->dikirim_pada);
    }

    public function test_reporter_can_revise_rejected_package_on_same_report_and_verifier_can_reverify_v2(): void
    {
        Storage::fake('local');
        $reporter = $this->reporter();
        $verifierRole = Role::firstOrCreate(['code' => 'verifikator_pusat'], ['name' => 'Verifikator Pusat']);
        $verifier = User::factory()->create(['role_id' => $verifierRole->id]);
        $cpcl = $this->cpcl('Jawa Barat', 'Subang');

        $this->actingAs($reporter)->post(route('reports.package.store', $cpcl), [
            '_action' => 'submit',
            'bast' => UploadedFile::fake()->createWithContent('bast-v1.pdf', "%PDF-1.4\nBAST v1"),
            'lpj' => UploadedFile::fake()->createWithContent('lpj-v1.pdf', "%PDF-1.4\nLPJ v1"),
            'dokumentasi' => UploadedFile::fake()->createWithContent('dok-v1.pptx', $this->minimalPptxBytes()),
        ])->assertRedirect('/laporan');

        $report = Report::query()->where('user_id', $reporter->id)->firstOrFail();
        $originalTicket = $report->nomor_tiket;

        $this->actingAs($verifier)->post(route('reports.verify', $report), [
            'hasil' => 'TIDAK_SESUAI',
            'catatan' => 'Perbaiki berkas LPJ.',
        ])->assertRedirect('/verifikasi/'.$report->id);

        $this->actingAs($reporter)->get(route('reports.show', $report))
            ->assertOk()
            ->assertSee('Perbaiki &amp; Kirim Revisi', false);

        $this->actingAs($reporter)->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Perbaikan')
            ->assertSee(route('reports.package.revise', $report), false);

        $this->actingAs($reporter)->get(route('reports.create'))
            ->assertOk()
            ->assertSee('Laporan dibuat')
            ->assertDontSee('Paket dibuat');

        $this->actingAs($reporter)->get(route('reports.package.revise', $report))
            ->assertOk()
            ->assertSee('Perbaiki berkas LPJ.');

        // Submitting empty revision fails validation
        $this->actingAs($reporter)->post(route('reports.package.revise.store', $report), [])
            ->assertSessionHasErrors('bast');

        // Revise only LPJ; BAST and DOKUMENTASI must carry over to V2
        $this->actingAs($reporter)->post(route('reports.package.revise.store', $report), [
            'lpj' => UploadedFile::fake()->createWithContent('lpj-v2.pdf', "%PDF-1.4\nLPJ v2"),
        ])->assertRedirect(route('reports.show', $report));

        $report->refresh();
        $this->assertSame($originalTicket, $report->nomor_tiket);
        $this->assertSame(2, $report->versi);
        $this->assertSame('TERKIRIM', $report->status);
        $this->assertNull($report->currentVerification());
        $this->assertSame(3, $report->attachments()->where('versi', 1)->count());
        $this->assertSame(3, $report->attachments()->where('versi', 2)->count());
        $this->assertDatabaseHas('report_attachments', [
            'report_id' => $report->id,
            'versi' => 2,
            'kategori' => 'BAST',
            'original_name' => 'bast-v1.pdf',
        ]);
        $this->assertDatabaseHas('report_attachments', [
            'report_id' => $report->id,
            'versi' => 2,
            'kategori' => 'LPJ',
            'original_name' => 'lpj-v2.pdf',
        ]);

        // V2 re-enters verifier queue and can be verified as SESUAI while preserving V1 history
        $this->actingAs($verifier)->get('/verifikasi')
            ->assertOk()
            ->assertSee($originalTicket);

        $this->actingAs($verifier)->post(route('reports.verify', $report), [
            'hasil' => 'SESUAI',
            'catatan' => 'Revisi V2 lengkap.',
        ])->assertRedirect('/verifikasi/'.$report->id);

        $this->assertDatabaseCount('report_verifications', 2);
        $this->assertSame('SESUAI', $report->fresh()->currentVerification()?->hasil);
    }

    public function test_package_rejects_renamed_fake_pdf_and_fake_or_oversized_pptx(): void
    {
        Storage::fake('local');
        $reporter = $this->reporter();
        $cpcl = $this->cpcl('Jawa Barat', 'Subang');

        $this->actingAs($reporter)->post(route('reports.package.store', $cpcl), [
            '_action' => 'draft',
            'bast' => UploadedFile::fake()->createWithContent('fake.pdf', 'not-a-pdf-header'),
            'dokumentasi' => UploadedFile::fake()->createWithContent('fake.pptx', "%PDF-1.4\nrenamed"),
        ])->assertSessionHasErrors(['bast', 'dokumentasi']);

        $oversizeResponse = $this->actingAs($reporter)->post(route('reports.package.store', $cpcl), [
            '_action' => 'draft',
            'dokumentasi' => UploadedFile::fake()->createWithContent('too-big.pptx', str_repeat('A', 25_000_001)),
        ])->assertSessionHasErrors('dokumentasi');
        $this->assertStringContainsString('25 MB', session('errors')->first('dokumentasi'));
        $this->assertStringNotContainsString('byte', strtolower(session('errors')->first('dokumentasi')));

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_updating_draft_attachment_deletes_old_draft_file_from_storage(): void
    {
        Storage::fake('local');
        $reporter = $this->reporter();
        $cpcl = $this->cpcl('Jawa Barat', 'Subang');

        $this->actingAs($reporter)->post(route('reports.package.store', $cpcl), [
            '_action' => 'draft',
            'bast' => UploadedFile::fake()->createWithContent('bast-1.pdf', "%PDF-1.4\nFirst draft"),
        ])->assertRedirect('/laporan');

        $report = Report::query()->where('user_id', $reporter->id)->firstOrFail();
        $oldPath = $report->attachments()->where('kategori', 'BAST')->firstOrFail()->path;
        Storage::disk('local')->assertExists($oldPath);

        $this->actingAs($reporter)->put(route('reports.package.update', $report), [
            '_action' => 'draft',
            'bast' => UploadedFile::fake()->createWithContent('bast-2.pdf', "%PDF-1.4\nSecond draft"),
        ])->assertRedirect(route('reports.package.edit', $report));

        $newAttachments = $report->attachments()->where('kategori', 'BAST')->get();
        $this->assertCount(1, $newAttachments);
        $this->assertSame('bast-2.pdf', $newAttachments->first()->original_name);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($newAttachments->first()->path);
    }

    public function test_reporter_optional_note_is_saved_and_escaped_on_detail_view(): void
    {
        Storage::fake('local');
        $reporter = $this->reporter();
        $cpcl = $this->cpcl('Jawa Barat', 'Subang');

        $this->actingAs($reporter)->post(route('reports.package.store', $cpcl), [
            '_action' => 'submit',
            'deskripsi' => 'Dokumen bertanda tangan <script>alert("xss")</script>',
            'bast' => UploadedFile::fake()->createWithContent('bast.pdf', "%PDF-1.4\nBAST"),
            'lpj' => UploadedFile::fake()->createWithContent('lpj.pdf', "%PDF-1.4\nLPJ"),
            'dokumentasi' => UploadedFile::fake()->createWithContent('dok.pptx', $this->minimalPptxBytes()),
        ])->assertRedirect('/laporan');

        $report = Report::query()->where('user_id', $reporter->id)->firstOrFail();
        $this->assertSame('Dokumen bertanda tangan <script>alert("xss")</script>', $report->deskripsi);

        $this->actingAs($reporter)->get(route('reports.show', $report))
            ->assertOk()
            ->assertSee('Dokumen bertanda tangan <script>alert("xss")</script>')
            ->assertDontSee('<script>alert("xss")</script>', false);
    }

    private function reporter(): User
    {
        $role = Role::firstOrCreate(['code' => 'pelapor_daerah'], ['name' => 'Pelapor Daerah']);

        return User::factory()->create(['role_id' => $role->id, 'provinsi' => 'Jawa Barat', 'kabupaten' => 'Subang']);
    }

    private function cpcl(string $province, string $regency): CpclRecord
    {
        return CpclRecord::create([
            'nama_di' => 'DI Pamanukan', 'provinsi' => $province, 'kabupaten' => $regency,
            'kecamatan' => 'Pamanukan', 'desa' => 'Mulyasari', 'kel_tani' => 'P3A Tirta',
        ]);
    }

    private function minimalPptxBytes(): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'sitera_pptx_test_');
        $this->assertNotFalse($tmpPath);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmpPath, \ZipArchive::OVERWRITE) === true);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"></Types>');
        $zip->addFromString('ppt/presentation.xml', '<?xml version="1.0" encoding="UTF-8"?><p:presentation xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"/>');
        $zip->close();
        $bytes = (string) file_get_contents($tmpPath);
        @unlink($tmpPath);

        return $bytes;
    }
}
