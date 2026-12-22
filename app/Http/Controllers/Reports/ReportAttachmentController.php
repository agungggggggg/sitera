<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Report;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReportAttachmentController extends Controller
{
    public function store(Request $request, Report $report): RedirectResponse
    {
        abort_unless($report->user_id === $request->user()->id && $report->cpcl_id === null, 404);
        abort_unless($report->status === 'DRAF', 422);
        abort_if($report->attachments()->count() >= 5, 422, 'Maksimal 5 lampiran.');

        $file = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,pdf,xls,xlsx,csv'],
        ], [
            'file.max' => 'Ukuran lampiran maksimal 10 MB.',
            'file.mimes' => 'Lampiran harus berformat JPG, JPEG, PNG, PDF, XLS, XLSX, atau CSV.',
        ])['file'];

        $path = $file->store('reports/'.$report->id, 'local');
        $report->attachments()->create([
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => mb_substr($file->getMimeType() ?: 'application/octet-stream', 0, 100),
            'size_bytes' => $file->getSize(),
        ]);

        $target = $report->koreksi_dari ? '/laporan/'.$report->id.'/koreksi/edit' : '/laporan/'.$report->id;

        return redirect($target)->with('status', 'Lampiran berhasil ditambahkan.');
    }
}
