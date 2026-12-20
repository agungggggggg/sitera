<section class="panel table-panel audit-panel" aria-labelledby="audit-card-title">
    <div class="audit-panel-heading">
        <div>
            <h2 id="audit-card-title">Audit Log</h2>
            <p>Riwayat tindakan administratif. Tampilan ini hanya-baca. Zona waktu mengikuti WIB (Asia/Jakarta).</p>
        </div>
    </div>

    <form class="audit-filter-form" method="GET" action="{{ url()->current() }}" aria-label="Filter Audit Log">
        @if (request()->query('view') === 'audit')
            <input type="hidden" name="view" value="audit">
        @endif
        @if (filled($auditFilters['per_page'] ?? ''))
            <input type="hidden" name="per_page" value="{{ $auditFilters['per_page'] }}">
        @endif
        <div class="audit-filter-main">
            <label class="audit-search">
                <span class="audit-sr-only">Cari aktor, objek, tindakan, atau hasil</span>
                <input name="q" type="search" maxlength="200" value="{{ $auditFilters['q'] ?? '' }}" placeholder="Cari aktor, objek, tindakan, atau hasil">
            </label>
            <label class="audit-select-wrap">
                <span class="audit-sr-only">Filter tindakan</span>
                <select class="audit-select" name="action" aria-label="Filter tindakan">
                    <option value="">Semua tindakan</option>
                    @foreach ($auditActions as $action => $label)
                        <option value="{{ $action }}" @selected(($auditFilters['action'] ?? '') === $action)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="audit-select-wrap">
                <span class="audit-sr-only">Filter hasil</span>
                <select class="audit-select" name="result" aria-label="Filter hasil">
                    <option value="">Semua hasil</option>
                    @foreach ($auditResults as $result => $label)
                        <option value="{{ $result }}" @selected(($auditFilters['result'] ?? '') === $result)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="audit-date-wrap">
                <span>Dari</span>
                <input class="audit-date-input" type="date" name="date_from" value="{{ $auditFilters['date_from'] ?? '' }}" aria-label="Tanggal dari">
            </label>
            <label class="audit-date-wrap">
                <span>Sampai</span>
                <input class="audit-date-input" type="date" name="date_to" value="{{ $auditFilters['date_to'] ?? '' }}" aria-label="Tanggal sampai">
            </label>
            <div class="audit-filter-actions">
                <button class="audit-filter-btn" type="submit">Filter</button>
                <a class="audit-reset" href="{{ route('admin.index', ['view' => 'audit']) }}">Reset</a>
            </div>
        </div>
    </form>

    @if ($errors->any() && empty($suppressAuditErrors))
        <div class="admin-error" role="alert"><strong>Periksa filter:</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="table-wrap audit-table-wrap" tabindex="0" role="region" aria-label="Audit log; geser horizontal untuk melihat kolom lainnya">
        <table class="data-table audit-table">
            <thead>
                <tr>
                    <th scope="col">WAKTU (WIB)</th>
                    <th scope="col">AKTOR</th>
                    <th scope="col">TINDAKAN</th>
                    <th scope="col">OBJEK</th>
                    <th scope="col">HASIL</th>
                    <th scope="col">RINCIAN</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($auditLogs as $log)
                    <tr>
                        <td class="audit-time">{{ $log->created_at->translatedFormat('j M Y, H.i') }} WIB</td>
                        <td class="audit-actor">{{ $log->display_actor }}</td>
                        <td class="audit-action">{{ $log->display_action }}</td>
                        <td class="audit-object">{{ $log->display_object }}</td>
                        <td><span class="audit-result {{ $log->result }}">{{ $log->display_result }}</span></td>
                        <td class="audit-details">{{ $log->display_details }}</td>
                    </tr>
                @empty
                    <tr><td class="audit-empty" colspan="6">Belum ada aktivitas yang sesuai filter.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($auditLogs->hasPages())
        <div class="audit-pagination">{{ $auditLogs->links() }}</div>
    @endif
</section>
<script>
    document.querySelectorAll('.audit-filter-main select, .audit-filter-main input[type="date"]').forEach((control) => {
        control.addEventListener('change', () => control.form.requestSubmit());
    });
</script>
