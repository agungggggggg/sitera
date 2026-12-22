<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CpclRecord;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $request->validate(['cakupan' => ['nullable', 'string', 'max:220']]);
        $scope = (string) $request->query('cakupan', 'Nasional');
        [$scopeType, $scopeValue] = array_pad(explode('|', $scope, 2), 2, '');
        $scopeProvince = '';
        if ($scopeType === 'kabupaten') {
            [$scopeProvince, $scopeValue] = array_pad(explode('~', $scopeValue, 2), 2, '');
        }
        if ($scopeType === 'provinsi') {
            $matchedProvince = CpclRecord::query()
                ->whereRaw('LOWER(provinsi) = ?', [mb_strtolower($scopeValue)])
                ->value('provinsi');
            if ($matchedProvince === null) {
                $scope = 'Nasional';
                $scopeType = 'Nasional';
                $scopeValue = '';
            } else {
                $scopeValue = $matchedProvince;
                $scope = 'provinsi|'.$matchedProvince;
            }
        } elseif ($scopeType === 'kabupaten') {
            $matched = CpclRecord::query()
                ->whereRaw('LOWER(provinsi) = ?', [mb_strtolower($scopeProvince)])
                ->whereRaw('LOWER(kabupaten) = ?', [mb_strtolower($scopeValue)])
                ->first(['provinsi', 'kabupaten']);
            if ($matched === null) {
                $scope = 'Nasional';
                $scopeType = 'Nasional';
                $scopeValue = '';
                $scopeProvince = '';
            } else {
                $scopeProvince = $matched->provinsi;
                $scopeValue = $matched->kabupaten;
                $scope = 'kabupaten|'.$scopeProvince.'~'.$scopeValue;
            }
        } else {
            $scope = 'Nasional';
            $scopeType = 'Nasional';
            $scopeValue = '';
            $scopeProvince = '';
        }
        $scopeRecords = fn () => CpclRecord::query()
            ->when($scopeType === 'provinsi', fn ($query) => $query->where('provinsi', $scopeValue))
            ->when($scopeType === 'kabupaten', fn ($query) => $query->where('provinsi', $scopeProvince)->where('kabupaten', $scopeValue));
        $scopeOptions = collect([['value' => 'Nasional', 'label' => 'Nasional']])
            ->merge(CpclRecord::query()->select('provinsi')->distinct()->orderBy('provinsi')->get()
                ->map(fn ($row) => ['value' => 'provinsi|'.$row->provinsi, 'label' => $row->provinsi]))
            ->merge(CpclRecord::query()->select('provinsi', 'kabupaten')->distinct()->orderBy('provinsi')->orderBy('kabupaten')->get()
                ->map(fn ($row) => ['value' => 'kabupaten|'.$row->provinsi.'~'.$row->kabupaten, 'label' => $row->kabupaten.' · '.$row->provinsi]));
        $chartTotal = $scopeRecords()->count();
        $noReportsCount = $scopeRecords()->whereDoesntHave('reports')->count();
        $draftCpclCount = $scopeRecords()->whereHas('reports', fn ($query) => $query->where('status', 'DRAF'))->count();
        $tidakSesuaiCpclCount = $scopeRecords()
            ->whereDoesntHave('reports', fn ($query) => $query->where('status', 'DRAF'))
            ->whereHas('reports', fn ($query) => $query->whereHas('verifications', fn ($v) => $v->whereColumn('report_verifications.versi', 'reports.versi')->where('hasil', 'TIDAK_SESUAI')))
            ->count();
        $sesuaiCpclCount = $scopeRecords()
            ->whereDoesntHave('reports', fn ($query) => $query->where('status', 'DRAF'))
            ->whereDoesntHave('reports', fn ($query) => $query->whereHas('verifications', fn ($v) => $v->whereColumn('report_verifications.versi', 'reports.versi')->where('hasil', 'TIDAK_SESUAI')))
            ->whereHas('reports', fn ($query) => $query->whereHas('verifications', fn ($v) => $v->whereColumn('report_verifications.versi', 'reports.versi')->where('hasil', 'SESUAI')))
            ->count();

        $recentCpcl = $scopeRecords()
            ->withCount('reports')
            ->withCount(['reports as draft_reports_count' => fn ($query) => $query->where('status', 'DRAF')])
            ->withCount(['reports as submitted_reports_count' => fn ($query) => $query->where('status', 'TERKIRIM')])
            ->withCount(['reports as sesuai_reports_count' => fn ($query) => $query->whereHas('verifications', fn ($v) => $v->whereColumn('report_verifications.versi', 'reports.versi')->where('hasil', 'SESUAI'))])
            ->withCount(['reports as tidak_sesuai_reports_count' => fn ($query) => $query->whereHas('verifications', fn ($v) => $v->whereColumn('report_verifications.versi', 'reports.versi')->where('hasil', 'TIDAK_SESUAI'))])
            ->orderByDesc('updated_at')
            ->limit(8)
            ->get();

        $statusCounts = [
            'Belum ada laporan' => $noReportsCount,
            'Draf' => $draftCpclCount,
            'Menunggu pemeriksaan' => max(0, $chartTotal - $noReportsCount - $draftCpclCount - $tidakSesuaiCpclCount - $sesuaiCpclCount),
            'Tidak sesuai' => $tidakSesuaiCpclCount,
            'Sesuai' => $sesuaiCpclCount,
        ];

        $statusColorMap = [
            'Belum ada laporan' => '#879ba5',
            'Draf' => '#086288',
            'Menunggu pemeriksaan' => '#d49a3a',
            'Tidak sesuai' => '#b9504c',
            'Sesuai' => '#39845a',
        ];
        $chartColors = array_values($statusColorMap);
        $circumference = 2 * pi() * 82;
        $dashOffset = 0.0;
        $chartSegments = [];
        $legendIndex = 0;
        foreach ($statusCounts as $statusLabel => $statusCount) {
            if ($statusCount >= 1 && $chartTotal >= 1) {
                $dashLength = $statusCount / $chartTotal * $circumference;
                $chartSegments[] = [
                    'index' => $legendIndex,
                    'label' => $statusLabel,
                    'count' => $statusCount,
                    'color' => $statusColorMap[$statusLabel],
                    'dash' => $dashLength,
                    'offset' => -$dashOffset,
                ];
                $dashOffset += $dashLength;
            }
            $legendIndex++;
        }

        return view('admin.dashboard', [
            'chartColors' => $chartColors,
            'chartTotal' => $chartTotal,
            'circumference' => $circumference,
            'chartSegments' => $chartSegments,
            'totalUsers' => User::query()->count(),
            'reporterCount' => User::query()->whereHas('role', fn ($query) => $query->where('code', 'pelapor_daerah'))->count(),
            'verifierCount' => User::query()->whereHas('role', fn ($query) => $query->where('code', 'verifikator_pusat'))->count(),
            'executiveCount' => User::query()->whereHas('role', fn ($query) => $query->where('code', 'pimpinan_kementan'))->count(),
            'cpclCount' => CpclRecord::query()->count(),
            'draftCount' => Report::query()->whereNotNull('cpcl_id')->where('status', 'DRAF')->count(),
            'submittedCount' => Report::query()->whereNotNull('cpcl_id')->where('status', 'TERKIRIM')->count(),
            'statusCounts' => $statusCounts,
            'scope' => $scope,
            'scopeOptions' => $scopeOptions,
            'recentUsers' => User::query()->with('role')->latest()->limit(6)->get(),
            'recentCpcl' => $recentCpcl,
        ]);
    }
}
