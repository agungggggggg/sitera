<?php

namespace App\Http\Controllers\Verification;

use App\Http\Controllers\Controller;
use App\Models\CpclRecord;
use App\Models\Report;
use App\Models\ReportVerification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VerifierDashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $request->validate(['cakupan' => ['nullable', 'string', 'max:220']]);
        $scope = (string) $request->query('cakupan', 'Nasional');
        $scopeOptions = collect([['value' => 'Nasional', 'label' => 'Nasional']])
            ->merge(CpclRecord::query()->where('aktif', true)->whereNotNull('provinsi')->select('provinsi')->distinct()->orderBy('provinsi')->get()
                ->map(fn ($row) => ['value' => 'provinsi|'.$row->provinsi, 'label' => $row->provinsi]))
            ->merge(CpclRecord::query()->where('aktif', true)->whereNotNull('kabupaten')->select('provinsi', 'kabupaten')->distinct()->orderBy('provinsi')->orderBy('kabupaten')->get()
                ->map(fn ($row) => ['value' => 'kabupaten|'.$row->provinsi.'~'.$row->kabupaten, 'label' => $row->kabupaten.' · '.$row->provinsi]));
        if (! $scopeOptions->contains('value', $scope)) {
            $scope = 'Nasional';
        }
        [$scopeType, $scopeValue] = array_pad(explode('|', $scope, 2), 2, '');
        [$scopeProvince, $scopeRegency] = $scopeType === 'kabupaten' ? array_pad(explode('~', $scopeValue, 2), 2, '') : ['', ''];
        $cpclScope = CpclRecord::query()
            ->where('aktif', true)
            ->when($scopeType === 'provinsi', fn ($query) => $query->where('provinsi', $scopeValue))
            ->when($scopeType === 'kabupaten', fn ($query) => $query->where('provinsi', $scopeProvince)->where('kabupaten', $scopeRegency));

        $cpclTotal = (clone $cpclScope)->count();
        $reportedCount = (clone $cpclScope)
            ->whereHas('reports', fn (Builder $reports) => $reports->where('status', 'TERKIRIM'))
            ->count();
        $sesuaiCount = (clone $cpclScope)
            ->whereExists(function ($sub): void {
                $sub->selectRaw('1')
                    ->from('reports as latest_r')
                    ->join('report_verifications as rv', function ($join): void {
                        $join->on('rv.report_id', '=', 'latest_r.id')
                            ->on('rv.versi', '=', 'latest_r.versi');
                    })
                    ->whereColumn('latest_r.cpcl_id', 'cpcl_records.id')
                    ->where('latest_r.status', 'TERKIRIM')
                    ->where('rv.hasil', 'SESUAI')
                    ->whereRaw('latest_r.id = (SELECT r2.id FROM reports as r2 WHERE r2.cpcl_id = cpcl_records.id AND r2.status = ? ORDER BY r2.dikirim_pada DESC, r2.id DESC LIMIT 1)', ['TERKIRIM']);
            })
            ->count();

        $cpclCounts = [
            'sesuai' => $sesuaiCount,
            'belum_sesuai' => max(0, $reportedCount - $sesuaiCount),
            'belum_melapor' => max(0, $cpclTotal - $reportedCount),
        ];

        $pending = Report::query()->where('status', 'TERKIRIM')
            ->whereDoesntHave('verifications', fn (Builder $v) => $v->whereColumn('report_verifications.versi', 'reports.versi'));
        $recentQueue = (clone $pending)->with(['user', 'cpclRecord'])->oldest('dikirim_pada')->limit(5)->get();
        $followUp = Report::query()
            ->whereHas('verifications', fn (Builder $v) => $v->whereColumn('report_verifications.versi', 'reports.versi')->where('hasil', 'TIDAK_SESUAI'))
            ->with(['verifications', 'cpclRecord'])->latest('updated_at')->limit(5)->get();

        return view('verifikasi.dashboard', [
            'pendingCount' => (clone $pending)->count(),
            'compliantCount' => Report::query()->whereHas('verifications', fn (Builder $v) => $v->whereColumn('report_verifications.versi', 'reports.versi')->where('hasil', 'SESUAI'))->count(),
            'nonCompliantCount' => Report::query()->whereHas('verifications', fn (Builder $v) => $v->whereColumn('report_verifications.versi', 'reports.versi')->where('hasil', 'TIDAK_SESUAI'))->count(),
            'reviewedCount' => ReportVerification::query()->count(),
            'recentQueue' => $recentQueue,
            'followUp' => $followUp,
            'cpclTotal' => $cpclTotal,
            'cpclCounts' => $cpclCounts,
            'scope' => $scope,
            'scopeOptions' => $scopeOptions,
        ]);
    }
}
