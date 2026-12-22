<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\CpclRecord;
use App\Models\Report;
use App\Models\ReportAttachment;
use App\Models\User;
use App\Notifications\SiteraEventNotification;
use App\Services\AuditLogger;
use App\Services\PackageDocumentValidator;
use App\Services\ReportSubmissionService;
use App\Services\ReportTicketGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class ReportPackageController extends Controller
{
    public function create(Request $request, CpclRecord $cpcl): View|RedirectResponse
    {
        $this->assertCpclRegion($request, $cpcl);
        $existing = Report::query()->where('user_id', $request->user()->id)->where('cpcl_id', $cpcl->id)->first();
        if ($existing) {
            return $existing->status === 'DRAF'
                ? redirect()->route('reports.package.edit', $existing)
                : redirect()->route('reports.show', $existing)->with('status', 'Laporan untuk CPCL ini sudah dikirim.');
        }

        return view('reports.package-form', ['cpcl' => $cpcl, 'report' => null, 'isRevision' => false]);
    }

    public function store(Request $request, CpclRecord $cpcl, ReportTicketGenerator $ticketGenerator, ReportSubmissionService $submissionService): RedirectResponse
    {
        $this->assertCpclRegion($request, $cpcl);
        $action = $this->requestedAction($request);
        $meta = $request->validate(['deskripsi' => ['nullable', 'string', 'max:2000']]);
        $deskripsi = trim((string) ($meta['deskripsi'] ?? ''));
        $files = $this->validatedFiles($request, $action === 'submit');
        $date = Carbon::now('Asia/Jakarta');

        $outcome = DB::transaction(function () use ($request, $cpcl, $ticketGenerator, $date, $deskripsi): array {
            $lockedCpcl = CpclRecord::query()->lockForUpdate()->findOrFail($cpcl->id);
            $existing = Report::query()->where('cpcl_id', $lockedCpcl->id)->first();
            if ($existing) {
                return ['existing' => $existing, 'report' => null];
            }

            $report = $ticketGenerator->generate(
                $date,
                fn (string $ticket): Report => Report::create([
                    'user_id' => $request->user()->id,
                    'cpcl_id' => $lockedCpcl->id,
                    'nomor_tiket' => $ticket,
                    'status' => 'DRAF',
                    'versi' => 1,
                    'tanggal_kejadian' => $date->toDateString(),
                    'provinsi' => $lockedCpcl->provinsi,
                    'kabupaten' => $lockedCpcl->kabupaten,
                    'kecamatan' => $lockedCpcl->kecamatan,
                    'desa' => $lockedCpcl->desa,
                    'nama_saluran' => $lockedCpcl->nama_di,
                    'jenis_kerusakan' => 'Paket CPCL',
                    'deskripsi' => $deskripsi !== '' ? $deskripsi : 'Laporan dokumen CPCL '.$lockedCpcl->kel_tani,
                    'sumber_isian' => 'MANUAL',
                ])
            );

            return ['existing' => null, 'report' => $report];
        });

        if ($outcome['existing'] !== null) {
            $existing = $outcome['existing'];
            abort_unless($existing->user_id === $request->user()->id, 409, 'CPCL ini sudah memiliki laporan aktif.');

            return redirect()->route($existing->status === 'DRAF' ? 'reports.package.edit' : 'reports.show', $existing);
        }

        $report = $outcome['report'];

        $this->storeAttachments($report, $files);

        if ($action === 'submit') {
            $submissionService->submit($request->user(), $report);

            return redirect('/laporan')->with('status', 'Laporan '.$report->nomor_tiket.' berhasil dikirim.');
        }

        return redirect('/laporan')->with('status', 'Draf laporan '.$report->nomor_tiket.' berhasil disimpan.');
    }

    public function edit(Request $request, Report $report): View
    {
        $this->assertEditable($request, $report);

        return view('reports.package-form', [
            'cpcl' => $report->cpclRecord()->firstOrFail(),
            'report' => $report->load('attachments'),
            'isRevision' => false,
        ]);
    }

    public function update(Request $request, Report $report, ReportSubmissionService $submissionService): RedirectResponse
    {
        $this->assertEditable($request, $report);
        $action = $this->requestedAction($request);
        $meta = $request->validate(['deskripsi' => ['nullable', 'string', 'max:2000']]);
        $deskripsi = trim((string) ($meta['deskripsi'] ?? ''));
        $files = $this->validatedFiles($request, $action === 'submit', $report);
        if ($deskripsi !== '') {
            $report->forceFill(['deskripsi' => $deskripsi])->save();
        }
        $this->storeAttachments($report, $files);

        if ($action === 'submit') {
            $submissionService->submit($request->user(), $report);

            return redirect('/laporan')->with('status', 'Laporan '.$report->nomor_tiket.' berhasil dikirim.');
        }

        return redirect()->route('reports.package.edit', $report)->with('status', 'Draf laporan '.$report->nomor_tiket.' berhasil diperbarui.');
    }

    public function revise(Request $request, Report $report): View
    {
        $this->assertRevisable($request, $report);

        return view('reports.package-form', [
            'cpcl' => $report->cpclRecord()->firstOrFail(),
            'report' => $report->load(['attachments', 'verifications.verifier']),
            'isRevision' => true,
        ]);
    }

    public function submitRevision(Request $request, Report $report, AuditLogger $auditLogger): RedirectResponse
    {
        $this->assertRevisable($request, $report);

        $meta = $request->validate(['deskripsi' => ['nullable', 'string', 'max:2000']]);
        $deskripsi = trim((string) ($meta['deskripsi'] ?? ''));
        $files = $request->validate([
            'bast' => ['nullable', 'file', 'max:10240', 'mimes:pdf', PackageDocumentValidator::pdfRule()],
            'lpj' => ['nullable', 'file', 'max:10240', 'mimes:pdf', PackageDocumentValidator::pdfRule()],
            'dokumentasi' => ['nullable', 'file', 'max:25600', 'mimes:pptx', PackageDocumentValidator::pptxRule()],
        ], [
            'bast.max' => 'Ukuran berkas BAST maksimal 10 MB.',
            'lpj.max' => 'Ukuran berkas LPJ maksimal 10 MB.',
            'dokumentasi.max' => 'Ukuran berkas dokumentasi maksimal 25 MB.',
            'bast.mimes' => 'Berkas BAST harus berformat PDF.',
            'lpj.mimes' => 'Berkas LPJ harus berformat PDF.',
            'dokumentasi.mimes' => 'Berkas dokumentasi harus berformat PPTX.',
        ]);

        if (! isset($files['bast']) && ! isset($files['lpj']) && ! isset($files['dokumentasi'])) {
            throw ValidationException::withMessages([
                'bast' => 'Unggah minimal satu berkas perbaikan sebelum mengirim ulang revisi.',
            ]);
        }

        $storedPaths = [];
        try {
            $nextVersion = DB::transaction(function () use ($request, $report, $files, $deskripsi, &$storedPaths): int {
                $locked = Report::query()->lockForUpdate()->findOrFail($report->id);
                $currentVerification = $locked->verifications()->where('versi', $locked->versi)->first();

                abort_unless(
                    $locked->user_id === $request->user()->id
                    && $locked->cpcl_id !== null
                    && $locked->status === 'TERKIRIM'
                    && $currentVerification?->hasil === 'TIDAK_SESUAI',
                    422,
                    'Laporan tidak berada pada status yang dapat direvisi.'
                );

                $previousVersion = $locked->versi;
                $nextVersion = $previousVersion + 1;
                $categories = ['bast' => 'BAST', 'lpj' => 'LPJ', 'dokumentasi' => 'DOKUMENTASI'];

                foreach ($categories as $input => $category) {
                    if (isset($files[$input])) {
                        $file = $files[$input];
                        $path = $file->store('reports/'.$locked->id.'/v'.$nextVersion, 'local');
                        $storedPaths[] = $path;
                        ReportAttachment::create([
                            'report_id' => $locked->id,
                            'kategori' => $category,
                            'versi' => $nextVersion,
                            'path' => $path,
                            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                            'mime_type' => mb_substr($file->getMimeType() ?: 'application/octet-stream', 0, 100),
                            'size_bytes' => $file->getSize(),
                        ]);

                        continue;
                    }

                    $carryOver = $locked->attachments()
                        ->where('versi', $previousVersion)
                        ->where('kategori', $category)
                        ->latest('id')
                        ->first();

                    if ($carryOver) {
                        ReportAttachment::create([
                            'report_id' => $locked->id,
                            'kategori' => $category,
                            'versi' => $nextVersion,
                            'path' => $carryOver->path,
                            'original_name' => $carryOver->original_name,
                            'mime_type' => $carryOver->mime_type,
                            'size_bytes' => $carryOver->size_bytes,
                        ]);
                    }
                }

                $updates = [
                    'versi' => $nextVersion,
                    'status' => 'TERKIRIM',
                    'dikirim_pada' => now(),
                ];
                if ($deskripsi !== '') {
                    $updates['deskripsi'] = $deskripsi;
                }
                $locked->forceFill($updates)->save();

                return $nextVersion;
            });
        } catch (Throwable $exception) {
            foreach ($storedPaths as $storedPath) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $exception;
        }

        try {
            $verifiers = User::query()->whereHas('role', fn ($q) => $q->where('code', 'verifikator_pusat'))->get();
            foreach ($verifiers as $verifier) {
                $verifier->notify(new SiteraEventNotification(
                    'koreksi_dikirim',
                    'Revisi laporan masuk',
                    $report->nomor_tiket.' (Versi '.$nextVersion.') telah dikirim ulang dan menunggu pemeriksaan.',
                    $report->id,
                    $report->nomor_tiket,
                ));
            }
        } catch (Throwable) {
            // Notification delivery failure does not roll back the committed revision.
        }

        $auditLogger->log($request->user(), 'report.submitted', 'success', 'report', $report->id, ['versi' => $nextVersion]);

        return redirect()->route('reports.show', $report)
            ->with('status', 'Revisi '.$report->nomor_tiket.' (Versi '.$nextVersion.') berhasil dikirim untuk diperiksa.');
    }

    private function requestedAction(Request $request): string
    {
        return $request->validate(['_action' => ['required', 'in:draft,submit']])['_action'];
    }

    private function validatedFiles(Request $request, bool $required, ?Report $report = null): array
    {
        $existing = [];
        foreach (['bast' => 'BAST', 'lpj' => 'LPJ', 'dokumentasi' => 'DOKUMENTASI'] as $input => $category) {
            $existing[$input] = $report?->attachments()->where('versi', $report->versi)->where('kategori', $category)->exists() ?? false;
        }

        return $request->validate([
            'bast' => [$required && ! $existing['bast'] ? 'required' : 'nullable', 'file', 'max:10240', 'mimes:pdf', PackageDocumentValidator::pdfRule()],
            'lpj' => [$required && ! $existing['lpj'] ? 'required' : 'nullable', 'file', 'max:10240', 'mimes:pdf', PackageDocumentValidator::pdfRule()],
            'dokumentasi' => [$required && ! $existing['dokumentasi'] ? 'required' : 'nullable', 'file', 'max:25600', 'mimes:pptx', PackageDocumentValidator::pptxRule()],
        ], [
            'bast.max' => 'Ukuran berkas BAST maksimal 10 MB.',
            'lpj.max' => 'Ukuran berkas LPJ maksimal 10 MB.',
            'dokumentasi.max' => 'Ukuran berkas dokumentasi maksimal 25 MB.',
            'bast.mimes' => 'Berkas BAST harus berformat PDF.',
            'lpj.mimes' => 'Berkas LPJ harus berformat PDF.',
            'dokumentasi.mimes' => 'Berkas dokumentasi harus berformat PPTX.',
        ]);
    }

    private function storeAttachments(Report $report, array $files): void
    {
        $categories = ['bast' => 'BAST', 'lpj' => 'LPJ', 'dokumentasi' => 'DOKUMENTASI'];
        foreach ($categories as $input => $category) {
            if (! isset($files[$input])) {
                continue;
            }
            $file = $files[$input];
            $previousAttachments = $report->attachments()
                ->where('versi', $report->versi)
                ->where('kategori', $category)
                ->get();

            $path = $file->store('reports/'.$report->id.'/v'.$report->versi, 'local');
            ReportAttachment::create([
                'report_id' => $report->id,
                'kategori' => $category,
                'versi' => $report->versi,
                'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'mime_type' => mb_substr($file->getMimeType() ?: 'application/octet-stream', 0, 100),
                'size_bytes' => $file->getSize(),
            ]);

            foreach ($previousAttachments as $oldAttachment) {
                $oldPath = $oldAttachment->path;
                $oldAttachment->delete();
                if ($oldPath !== $path && ! ReportAttachment::query()->where('path', $oldPath)->exists()) {
                    Storage::disk('local')->delete($oldPath);
                }
            }
        }
    }

    private function assertCpclRegion(Request $request, CpclRecord $cpcl): void
    {
        $user = $request->user();
        abort_unless(
            $cpcl->aktif
            && mb_strtolower((string) $user->provinsi) === mb_strtolower((string) $cpcl->provinsi)
            && mb_strtolower((string) $user->kabupaten) === mb_strtolower((string) $cpcl->kabupaten),
            404
        );
    }

    private function assertEditable(Request $request, Report $report): void
    {
        abort_unless($report->user_id === $request->user()->id, 404);
        abort_unless($report->status === 'DRAF' && $report->cpcl_id !== null, 404);
    }

    private function assertRevisable(Request $request, Report $report): void
    {
        abort_unless($report->user_id === $request->user()->id, 404);
        abort_unless($report->cpcl_id !== null && $report->status === 'TERKIRIM', 404);
        abort_unless($report->currentVerification()?->hasil === 'TIDAK_SESUAI', 422, 'Revisi hanya tersedia untuk laporan dengan hasil Tidak sesuai.');
    }
}
