<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CpclRecord;
use App\Services\AuditLogger;
use App\Services\RegionCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminCpclController extends Controller
{
    public function destroy(Request $request, CpclRecord $cpcl, AuditLogger $auditLogger): RedirectResponse
    {
        DB::transaction(function () use ($cpcl): void {
            $locked = CpclRecord::query()->lockForUpdate()->findOrFail($cpcl->id);

            if ($locked->reports()->exists()) {
                throw ValidationException::withMessages([
                    'cpcl' => 'Data CPCL tidak dapat dihapus karena sudah digunakan pada laporan.',
                ]);
            }

            $locked->delete();
        });

        $auditLogger->log($request->user(), 'cpcl.deleted', 'success', 'cpcl', $cpcl->id);

        return redirect()->route('admin.index', ['view' => 'cpcl'])
            ->with('status', 'Data CPCL berhasil dihapus.');
    }

    public function store(Request $request, RegionCatalog $regions): RedirectResponse
    {
        $data = $request->validate([
            'no' => ['nullable', 'string', 'max:30'],
            'nama_di' => ['required', 'string', 'max:150'],
            'kewenangan' => ['nullable', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'provinsi' => ['required', 'string', 'max:100'],
            'kabupaten' => ['required', 'string', 'max:100'],
            'kecamatan' => ['required', 'string', 'max:100'],
            'desa' => ['required', 'string', 'max:100'],
            'kel_tani' => ['required', 'string', 'max:150'],
            'nama_ketua' => ['nullable', 'string', 'max:150'],
            'realisasi' => ['nullable', 'string', 'max:100'],
            'luas_ha' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'x' => ['nullable', 'numeric', 'between:-180,180'],
            'y' => ['nullable', 'numeric', 'between:-90,90'],
        ]);

        foreach (['no', 'nama_di', 'kewenangan', 'keterangan', 'provinsi', 'kabupaten', 'kecamatan', 'desa', 'kel_tani', 'nama_ketua', 'realisasi'] as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $data[$field] = preg_replace('/\s+/', ' ', trim($data[$field])) ?? '';
            }
        }

        if (str_contains($data['provinsi'], '|') || str_contains($data['provinsi'], '~')) {
            throw ValidationException::withMessages(['provinsi' => 'Provinsi tidak valid.']);
        }
        if (str_contains($data['kabupaten'], '|') || str_contains($data['kabupaten'], '~')) {
            throw ValidationException::withMessages(['kabupaten' => 'Kabupaten/Kota tidak valid.']);
        }

        [$canonicalProvince, $canonicalRegency] = $regions->normalizePair($data['provinsi'], $data['kabupaten']);
        if ($regions->canonicalProvince($data['provinsi']) === null) {
            throw ValidationException::withMessages(['provinsi' => 'Provinsi tidak ditemukan dalam daftar wilayah resmi.']);
        }
        if ($regions->canonicalRegency($canonicalProvince, $data['kabupaten']) === null) {
            throw ValidationException::withMessages(['kabupaten' => 'Kabupaten/Kota tidak sesuai dengan provinsi yang dipilih.']);
        }

        $data['provinsi'] = $canonicalProvince;
        $data['kabupaten'] = $canonicalRegency;
        $data['created_by'] = $request->user()->id;

        $record = DB::transaction(function () use ($data): CpclRecord {
            $duplicate = CpclRecord::query()
                ->whereRaw('LOWER(provinsi) = ?', [mb_strtolower($data['provinsi'])])
                ->whereRaw('LOWER(kabupaten) = ?', [mb_strtolower($data['kabupaten'])])
                ->whereRaw('LOWER(kecamatan) = ?', [mb_strtolower($data['kecamatan'])])
                ->whereRaw('LOWER(desa) = ?', [mb_strtolower($data['desa'])])
                ->whereRaw('LOWER(kel_tani) = ?', [mb_strtolower($data['kel_tani'])])
                ->lockForUpdate()
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['kel_tani' => 'Identitas CPCL dengan wilayah tersebut sudah terdaftar.']);
            }

            return CpclRecord::create($data);
        });

        app(AuditLogger::class)->log($request->user(), 'cpcl.created', 'success', 'cpcl', $record->id);

        return redirect()->route('admin.index', ['view' => 'cpcl'])->with('status', 'Data CPCL berhasil ditambahkan.');
    }
}
