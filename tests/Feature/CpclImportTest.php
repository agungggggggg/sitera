<?php

namespace Tests\Feature;

use App\Models\CpclImportBatch;
use App\Models\CpclRecord;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CpclImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_preview_and_confirm_new_csv_cpcl_rows(): void
    {
        $admin = $this->userWithRole('super_admin');
        $csv = "No.,Nama DI,Kewenangan,Keterangan,Provinsi,Kab_Kota,Kecamatan,Desa/Kelurahan,Kel_Tani,Nama Ketua,Realisasi,Luas_ha,X,Y\n"
            . "1,DI Pamanukan,Kabupaten/Kota,Referensi,Jawa Barat,Subang,Pamanukan,Mulyasari,P3A Tirta,Sutrisno,1,25.0,107.1234,-6.1234\n";
        $file = UploadedFile::fake()->createWithContent('cpcl.csv', $csv);

        $preview = $this->actingAs($admin)->post('/admin/cpcl/import/preview', ['file' => $file]);
        $preview->assertOk()->assertSee('Baru valid')->assertSee('P3A Tirta');
        $this->assertDatabaseCount('cpcl_records', 0);

        $batch = CpclImportBatch::query()->firstOrFail();
        $confirm = $this->post('/admin/cpcl/import/' . $batch->id . '/confirm');
        $confirm->assertRedirect(route('admin.index', ['view' => 'imports']))
            ->assertSessionHas('status')
            ->assertSessionHas('import_result');

        $this->followRedirects($confirm)
            ->assertOk()
            ->assertSee('Ditambahkan')
            ->assertSee('Lihat audit log')
            ->assertSee('Impor file lain');

        $this->assertDatabaseHas('cpcl_records', [
            'nama_di' => 'DI Pamanukan',
            'kel_tani' => 'P3A Tirta',
            'kabupaten' => 'Subang',
        ]);
    }

    public function test_import_preview_rejects_wrong_role(): void
    {
        $reporter = $this->userWithRole('pelapor_daerah');
        $file = UploadedFile::fake()->createWithContent('cpcl.csv', "No.,Nama DI\n1,DI\n");

        $this->actingAs($reporter)->post('/admin/cpcl/import/preview', ['file' => $file])->assertForbidden();
    }

    public function test_import_preview_rejects_corrupt_xlsx_and_xls_files(): void
    {
        $admin = $this->userWithRole('super_admin');
        $corruptXlsxFile = UploadedFile::fake()->create('cpcl.xlsx', 10, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $xlsFile = UploadedFile::fake()->create('cpcl.xls', 10, 'application/vnd.ms-excel');

        $this->actingAs($admin)->post('/admin/cpcl/import/preview', ['file' => $corruptXlsxFile])
            ->assertSessionHasErrors('file');
        $this->actingAs($admin)->post('/admin/cpcl/import/preview', ['file' => $xlsFile])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('cpcl_import_batches', 0);
        $this->assertDatabaseCount('cpcl_records', 0);
    }

    public function test_super_admin_can_import_valid_xlsx_with_comma_decimals_and_region_normalization(): void
    {
        $admin = $this->userWithRole('super_admin');
        $xlsxPath = $this->buildXlsxFile([
            ['TEMPLATE DATA DAERAH IRIGASI (SIAP ISI)'],
            ['No.', 'Nama DI', 'Kewenangan', 'Keterangan', 'Provinsi', 'Kab_Kota', 'Kecamatan', 'Desa/Kelurahan', 'Kel_Tani', 'Nama Ketua', 'Realisasi', 'Luas_ha', 'X', 'Y'],
            ['1', 'DI Cipunagara', 'Kabupaten/Kota', 'Pusat-P1', 'jawa barat', 'Kab. Subang', 'Pamanukan', 'Mulyasari', 'P3A XLSX', 'Budi', '1', '25,5', '107,1234', '-6,1234'],
            ['2', 'DI Mataram', 'Pusat', 'Pusat-P1', 'DI Yogyakarta', 'Sleman', 'Seyegan', 'Margokaton', 'P3A DIY', 'Budi Santoso', '1', '24,0', '110,3017', '-7,7289'],
        ]);

        try {
            $upload = new UploadedFile(
                $xlsxPath,
                'cpcl-valid.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            );

            $this->actingAs($admin)->post('/admin/cpcl/import/preview', ['file' => $upload])
                ->assertOk()
                ->assertSee('Baru valid')
                ->assertSee('P3A XLSX');

            $batch = CpclImportBatch::query()->latest()->firstOrFail();
            $this->assertSame(['Baru valid' => 2, 'Duplikat' => 0, 'Konflik' => 0, 'Tidak valid' => 0], $batch->summary);

            $this->post('/admin/cpcl/import/' . $batch->id . '/confirm')
                ->assertRedirect(route('admin.index', ['view' => 'imports']));

            $this->assertDatabaseHas('cpcl_records', [
                'nama_di' => 'DI Cipunagara',
                'provinsi' => 'Jawa Barat',
                'kabupaten' => 'Subang',
                'kel_tani' => 'P3A XLSX',
                'luas_ha' => 25.5,
            ]);
            $this->assertDatabaseHas('cpcl_records', [
                'nama_di' => 'DI Mataram',
                'provinsi' => 'Daerah Istimewa Yogyakarta',
                'kabupaten' => 'Sleman',
                'kel_tani' => 'P3A DIY',
            ]);
        } finally {
            @unlink($xlsxPath);
        }
    }

    public function test_import_preview_rejects_out_of_range_coordinates_and_overlong_fields(): void
    {
        $admin = $this->userWithRole('super_admin');
        $overlongDi = str_repeat('A', 151);
        $csv = "No.,Nama DI,Kewenangan,Keterangan,Provinsi,Kab_Kota,Kecamatan,Desa/Kelurahan,Kel_Tani,Nama Ketua,Realisasi,Luas_ha,X,Y\n"
            . "1,DI Bad Coord,Kabupaten/Kota,Ref,Jawa Barat,Subang,Pamanukan,Mulyasari,P3A BadCoord,Ali,1,10,250.0,-6.0\n"
            . "2,{$overlongDi},Kabupaten/Kota,Ref,Jawa Barat,Subang,Pamanukan,Desa2,P3A Long,Ali,1,10,107.0,-6.0\n";
        $file = UploadedFile::fake()->createWithContent('invalid-ranges.csv', $csv);

        $this->actingAs($admin)->post('/admin/cpcl/import/preview', ['file' => $file])->assertOk();
        $batch = CpclImportBatch::query()->latest()->firstOrFail();

        $this->assertSame(['Baru valid' => 0, 'Duplikat' => 0, 'Konflik' => 0, 'Tidak valid' => 2], $batch->summary);
        $this->assertStringContainsString('-180', $batch->rows[0]['_reason']);
        $this->assertStringContainsString('150', $batch->rows[1]['_reason']);
    }

    public function test_template_xlsx_matches_styled_spreadsheet_and_csv_export_imports_cleanly(): void
    {
        $admin = $this->userWithRole('super_admin');

        $this->actingAs($admin)->get('/admin/cpcl/template.csv')
            ->assertRedirect('/admin/cpcl/template.xlsx');

        $response = $this->actingAs($admin)->get(route('admin.cpcl.import.template'));
        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->assertHeader('content-disposition', 'attachment; filename="template-impor-cpcl-sitera.xlsx"');

        $tmpPath = tempnam(sys_get_temp_dir(), 'cpcl_tpl_test_');
        $this->assertNotFalse($tmpPath);
        file_put_contents($tmpPath, $response->getContent());

        try {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($tmpPath) === true);

            $workbookXml = $zip->getFromName('xl/workbook.xml');
            $stylesXml = $zip->getFromName('xl/styles.xml');
            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();

            $this->assertIsString($workbookXml);
            $this->assertIsString($stylesXml);
            $this->assertIsString($sheetXml);
            $this->assertStringContainsString('name="Template_Kosong"', $workbookXml);
            $this->assertStringContainsString('TEMPLATE DATA DAERAH IRIGASI (SIAP ISI)', $sheetXml);
            $this->assertStringContainsString('TOTAL:', $sheetXml);
            $this->assertStringContainsString('COUNTA(B3:B102)', $sheetXml);
            $this->assertStringContainsString('SUM(L3:L102)', $sheetXml);
            $this->assertStringContainsString('ySplit="2"', $sheetXml);
            $this->assertStringContainsString('<autoFilter ref="A2:N102"/>', $sheetXml);

            $dom = new \DOMDocument;
            $this->assertTrue($dom->loadXML($sheetXml));
            $xpath = new \DOMXPath($dom);
            $xpath->registerNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

            $headerTexts = [];
            foreach ($xpath->query('//m:row[@r="2"]/m:c/m:is/m:t') as $node) {
                $headerTexts[] = $node->textContent;
            }
            $this->assertSame([
                'No.',
                'Nama DI',
                'Kewenangan',
                'Keterangan',
                'Provinsi',
                'Kab_Kota',
                'Kecamatan',
                'Desa/Kelurahan',
                'Kel_Tani',
                'Nama Ketua',
                'Realisasi',
                'Luas_ha',
                'X',
                'Y',
            ], $headerTexts);

            $this->assertStringContainsString('FFA9D08E', $stylesXml);
            $this->assertStringContainsString('FFF4B084', $stylesXml);
            $this->assertStringContainsString('FF548235', $stylesXml);
            $this->assertStringContainsString('FFFCE4D6', $stylesXml);
        } finally {
            @unlink($tmpPath);
        }

        $uploadedTemplate = "TEMPLATE DATA DAERAH IRIGASI (SIAP ISI),,,,,,,,,TOTAL:,,,,\n"
            . "No.,Nama DI,Kewenangan,Keterangan,Provinsi,Kab_Kota,Kecamatan,Desa/Kelurahan,Kel_Tani,Nama Ketua,Realisasi,Luas_ha,X,Y\n"
            . "1,D.I. Way Gatel,Kabupaten/Kota,Pusat-P1,Lampung,Pringsewu,Gadingrejo,Wates,P3A Tirta Bersama,Arifin,1,25,105.0044,-5.3749\n";
        $file = UploadedFile::fake()->createWithContent('template-contoh.csv', "\xEF\xBB\xBF" . $uploadedTemplate);

        $this->actingAs($admin)->post('/admin/cpcl/import/preview', ['file' => $file])
            ->assertOk()
            ->assertSee('D.I. Way Gatel')
            ->assertSee('P3A Tirta Bersama');

        $batch = CpclImportBatch::query()->latest()->firstOrFail();
        $this->assertSame(['Baru valid' => 1, 'Duplikat' => 0, 'Konflik' => 0, 'Tidak valid' => 0], $batch->summary);

        $this->post('/admin/cpcl/import/' . $batch->id . '/confirm')
            ->assertRedirect(route('admin.index', ['view' => 'imports']));
        $this->assertDatabaseHas('cpcl_records', [
            'nama_di' => 'D.I. Way Gatel',
            'provinsi' => 'Lampung',
            'kabupaten' => 'Pringsewu',
            'kel_tani' => 'P3A Tirta Bersama',
        ]);
    }

    public function test_cancel_import_deletes_batch_and_redirects_to_imports_view(): void
    {
        $admin = $this->userWithRole('super_admin');
        $csv = "No.,Nama DI,Kewenangan,Keterangan,Provinsi,Kab_Kota,Kecamatan,Desa/Kelurahan,Kel_Tani,Nama Ketua,Realisasi,Luas_ha,X,Y\n"
            . "1,DI Batal,Kabupaten/Kota,Referensi,Jawa Barat,Subang,Pamanukan,Mulyasari,P3A Batal,Sutrisno,1,25.0,107.1234,-6.1234\n";
        $file = UploadedFile::fake()->createWithContent('cpcl.csv', $csv);

        $this->actingAs($admin)->post('/admin/cpcl/import/preview', ['file' => $file])->assertOk();
        $batch = CpclImportBatch::query()->firstOrFail();

        $this->post('/admin/cpcl/import/' . $batch->id . '/cancel')
            ->assertRedirect(route('admin.index', ['view' => 'imports']))
            ->assertSessionHas('status');

        $this->assertDatabaseCount('cpcl_import_batches', 0);
        $this->assertDatabaseCount('cpcl_records', 0);
    }

    public function test_preview_classifies_existing_duplicate_conflict_repeated_and_invalid_rows(): void
    {
        $admin = $this->userWithRole('super_admin');
        CpclRecord::create([
            'no' => 'CPCL-1',
            'nama_di' => 'DI Existing',
            'kewenangan' => 'Kabupaten/Kota',
            'keterangan' => 'Referensi',
            'provinsi' => 'Jawa Barat',
            'kabupaten' => 'Subang',
            'kecamatan' => 'Pamanukan',
            'desa' => 'Mulyasari',
            'kel_tani' => 'P3A Existing',
            'nama_ketua' => 'Sutrisno',
            'realisasi' => '1',
            'luas_ha' => 25.0,
            'x' => 107.1234,
            'y' => -6.1234,
        ]);
        CpclRecord::create([
            'no' => 'CPCL-2',
            'nama_di' => 'DI Conflict Original',
            'provinsi' => 'Jawa Barat',
            'kabupaten' => 'Subang',
            'kecamatan' => 'Pamanukan',
            'desa' => 'Sukamandi',
            'kel_tani' => 'P3A Conflict',
        ]);
        $csv = "No.,Nama DI,Kewenangan,Keterangan,Provinsi,Kab_Kota,Kecamatan,Desa/Kelurahan,Kel_Tani,Nama Ketua,Realisasi,Luas_ha,X,Y\n"
            . "CPCL-1,DI Existing,Kabupaten/Kota,Referensi,Jawa Barat,Subang,Pamanukan,Mulyasari,P3A Existing,Sutrisno,1,25.0,107.1234,-6.1234\n"
            . "CPCL-2,DI Changed,Kabupaten/Kota,Referensi,Jawa Barat,Subang,Pamanukan,Sukamandi,P3A Conflict,Sutrisno,1,25.0,107.1234,-6.1234\n"
            . "CPCL-3,DI New,Kabupaten/Kota,Referensi,Jawa Barat,Subang,Pamanukan,Legonkulon,P3A New,Siti,2,10.0,107.1,-6.1\n"
            . "CPCL-3,DI New,Kabupaten/Kota,Referensi,Jawa Barat,Subang,Pamanukan,Legonkulon,P3A New,Siti,2,10.0,107.1,-6.1\n"
            . "CPCL-4,DI Conflict First,Kabupaten/Kota,Referensi,Jawa Barat,Subang,Pamanukan,Desa Konflik,P3A Conflict In File,Siti,2,10.0,107.1,-6.1\n"
            . "CPCL-4,DI Conflict Second,Kabupaten/Kota,Referensi,Jawa Barat,Subang,Pamanukan,Desa Konflik,P3A Conflict In File,Siti,2,10.0,107.1,-6.1\n"
            . "5,,,,,,,,,,,,,\n";
        $file = UploadedFile::fake()->createWithContent('cpcl-matrix.csv', $csv);

        $this->actingAs($admin)->post('/admin/cpcl/import/preview', ['file' => $file])->assertOk();

        $batch = CpclImportBatch::query()->firstOrFail();
        $this->assertSame([
            'Baru valid' => 1,
            'Duplikat' => 2,
            'Konflik' => 3,
            'Tidak valid' => 1,
        ], $batch->summary);
        $this->assertSame(['Duplikat', 'Konflik', 'Baru valid', 'Duplikat', 'Konflik', 'Konflik', 'Tidak valid'], array_column($batch->rows, '_status'));

        $this->post('/admin/cpcl/import/' . $batch->id . '/confirm')->assertRedirect(route('admin.index', ['view' => 'imports']));
        $this->assertDatabaseCount('cpcl_records', 3);
        $this->assertDatabaseHas('cpcl_records', ['nama_di' => 'DI Existing', 'kel_tani' => 'P3A Existing']);
        $this->assertDatabaseHas('cpcl_records', ['nama_di' => 'DI New', 'kel_tani' => 'P3A New']);
        $this->assertDatabaseHas('cpcl_records', ['nama_di' => 'DI Conflict Original', 'kel_tani' => 'P3A Conflict']);
    }

    public function test_preview_caps_rendered_rows_at_100_while_confirm_imports_all_rows(): void
    {
        $admin = $this->userWithRole('super_admin');
        $lines = ["No.,Nama DI,Kewenangan,Keterangan,Provinsi,Kab_Kota,Kecamatan,Desa/Kelurahan,Kel_Tani,Nama Ketua,Realisasi,Luas_ha,X,Y"];
        for ($i = 1; $i <= 150; $i++) {
            $lines[] = "{$i},DI Cap {$i},Kabupaten/Kota,Ref,Jawa Barat,Subang,Pamanukan,Desa {$i},P3A Cap {$i},Ketua {$i},1,10.0,107.1,-6.1";
        }
        $file = UploadedFile::fake()->createWithContent('cpcl-150.csv', implode("\n", $lines)."\n");

        $preview = $this->actingAs($admin)->post('/admin/cpcl/import/preview', ['file' => $file]);
        $preview->assertOk()
            ->assertSee('Menampilkan 100 dari 150 baris')
            ->assertSee('P3A Cap 1')
            ->assertDontSee('P3A Cap 150');

        $batch = CpclImportBatch::query()->latest()->firstOrFail();
        $this->assertSame(150, $batch->summary['Baru valid']);

        $this->post('/admin/cpcl/import/'.$batch->id.'/confirm')
            ->assertRedirect(route('admin.index', ['view' => 'imports']));
        $this->assertDatabaseCount('cpcl_records', 150);
    }

    private function userWithRole(string $code): User
    {
        $role = Role::firstOrCreate(['code' => $code], ['name' => $code]);

        return User::factory()->create(['role_id' => $role->id]);
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     */
    private function buildXlsxFile(array $rows): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'sitera_test_xlsx_');
        $this->assertNotFalse($tmpPath);

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmpPath, \ZipArchive::OVERWRITE) === true);

        $sheetRows = '';
        foreach ($rows as $rowIndex => $row) {
            $r = $rowIndex + 1;
            $cells = '';
            foreach ($row as $colIndex => $val) {
                $col = chr(65 + $colIndex);
                $escaped = htmlspecialchars($val, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $cells .= '<c r="'.$col.$r.'" t="inlineStr"><is><t>'.$escaped.'</t></is></c>';
            }
            $sheetRows .= '<row r="'.$r.'">'.$cells.'</row>';
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$sheetRows.'</sheetData></worksheet>');
        $zip->close();

        return $tmpPath;
    }
}
