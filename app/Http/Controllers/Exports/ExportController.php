<?php

namespace App\Http\Controllers\Exports;

use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Services\ExecutiveReportFilters;
use App\Services\ReportCsvExporter;
use App\Services\ReportPdfExporter;
use App\Services\ReportXlsxExporter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    public const MAX_PDF_ROWS = 1000;

    public function download(Request $request, ReportXlsxExporter $xlsxExporter, ReportPdfExporter $pdfExporter, ReportCsvExporter $csvExporter): Response|View
    {
        $role = $request->user()->role?->code;
        abort_unless(in_array($role, ['pelapor_daerah', 'verifikator_pusat', 'pimpinan_kementan'], true), 403);

        if (! $request->filled('format')) {
            return view('exports.index');
        }

        $format = strtolower((string) $request->input('format'));
        abort_unless(in_array($format, ['csv', 'xlsx', 'pdf'], true), 422);

        $query = Report::query()->with('user')->where('status', 'TERKIRIM');

        if ($role === 'pelapor_daerah') {
            $query->where('user_id', $request->user()->id);
        }

        $filters = app(ExecutiveReportFilters::class)->filters($request);
        app(ExecutiveReportFilters::class)->applyFilters($query, $filters);
        app(ExecutiveReportFilters::class)->applySort($query, $filters['sort']);

        if ($format === 'pdf') {
            $count = (clone $query)->count();
            if ($count > self::MAX_PDF_ROWS) {
                $message = 'Data terlalu banyak untuk ekspor PDF ('.$count.' baris, maksimal '.number_format(self::MAX_PDF_ROWS, 0, ',', '.').' baris). Gunakan filter wilayah/tanggal atau unduh format Excel (.xlsx) / CSV.';
                if ($request->expectsJson()) {
                    return response()->json(['message' => $message], 422);
                }

                $referer = (string) $request->headers->get('referer', '');
                $refererHost = parse_url($referer, PHP_URL_HOST);
                $safeTarget = ($referer !== '' && $refererHost === $request->getHost())
                    ? $referer
                    : route('exports.csv');

                return redirect()->to($safeTarget)
                    ->withErrors(['export' => $message]);
            }
        }

        if ($format === 'csv') {
            return $csvExporter->response($query->lazy(500));
        }

        $reports = $query->get();

        if ($format === 'pdf') {
            return response($pdfExporter->export($reports), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="sitera-rekap-'.now()->format('Ymd-His').'.pdf"',
            ]);
        }

        return $format === 'xlsx'
            ? response($xlsxExporter->export($reports), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="sitera-rekap-'.now()->format('Ymd-His').'.xlsx"',
            ])
            : $csvExporter->response($reports);
    }

    public function csv(Request $request, ?ReportCsvExporter $csvExporter = null): StreamedResponse
    {
        $exporter = $csvExporter ?? app(ReportCsvExporter::class);
        $reports = $this->queryFor($request)->latest('dikirim_pada')->lazy(500);

        return $exporter->response($reports);
    }

    private function queryFor(Request $request)
    {
        abort_unless(strtolower((string) $request->input('format', 'csv')) === 'csv', 422);
        $query = Report::query()->with('user')->where('status', 'TERKIRIM');
        $role = $request->user()->role?->code;
        if ($role === 'pelapor_daerah') {
            $query->where('user_id', $request->user()->id);
        } elseif (! in_array($role, ['verifikator_pusat', 'pimpinan_kementan'], true)) {
            abort(403);
        }
        $filters = app(ExecutiveReportFilters::class)->filters($request);
        app(ExecutiveReportFilters::class)->applyFilters($query, $filters);

        return $query;
    }
}
