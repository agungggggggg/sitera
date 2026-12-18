@php
    $monthNames = [
        '01' => 'Januari',
        '02' => 'Februari',
        '03' => 'Maret',
        '04' => 'April',
        '05' => 'Mei',
        '06' => 'Juni',
        '07' => 'Juli',
        '08' => 'Agustus',
        '09' => 'September',
        '10' => 'Oktober',
        '11' => 'November',
        '12' => 'Desember',
    ];
    $currentYear = now()->year;
    $activeBulan = (string) ($filters['bulan'] ?? '');
    [$parsedYear, $parsedMonth] = array_pad(explode('-', $activeBulan, 2), 2, '');
    $selectedYear = preg_match('/^\d{4}$/', $parsedYear) ? (int) $parsedYear : $currentYear;
    $selectedMonth = preg_match('/^\d{2}$/', $parsedMonth) ? $parsedMonth : '';
    $yearOptions = collect(range($currentYear - 2, $currentYear + 1))
        ->push($selectedYear)
        ->unique()
        ->sortDesc()
        ->values();

    $statusLabels = [
        'MENUNGGU' => 'Menunggu pemeriksaan',
        'TIDAK_SESUAI' => 'Tidak sesuai',
        'SESUAI' => 'Sesuai',
    ];
    $activeChips = [];
    foreach ([
        'provinsi' => 'Provinsi',
        'kabupaten' => 'Kabupaten/Kota',
        'kecamatan' => 'Kecamatan',
        'desa' => 'Desa/Kelurahan',
        'kelompok' => 'Kelompok tani',
        'nama_di' => 'Nama DI',
    ] as $key => $label) {
        if (! empty($filters[$key])) {
            $activeChips[] = $label . ': ' . $filters[$key];
        }
    }
    if (! empty($filters['status']) && isset($statusLabels[$filters['status']])) {
        $activeChips[] = 'Status: ' . $statusLabels[$filters['status']];
    }
    if (! empty($filters['q'])) {
        $activeChips[] = 'Cari: ' . $filters['q'];
    }
@endphp

<div class="sitera-export-modal" id="sitera-export-modal" role="dialog" aria-modal="true" aria-labelledby="sitera-export-title" hidden>
    <div class="sitera-export-dialog">
        <div class="sitera-export-head">
            <div>
                <span class="sitera-export-kicker">REKAP DATA PIMPINAN</span>
                <h2 id="sitera-export-title">EKSPOR REKAP EXCEL (.XLSX)</h2>
            </div>
            <button class="sitera-export-close" type="button" data-export-modal-close aria-label="Tutup popup ekspor">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6l-12 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            </button>
        </div>

        <form class="sitera-export-body" id="sitera-export-form" method="get" action="{{ route('exports.csv') }}">
            <input type="hidden" name="format" value="xlsx">
            @foreach (['q', 'provinsi', 'kabupaten', 'kecamatan', 'desa', 'kelompok', 'nama_di', 'status', 'sort'] as $carryKey)
                @if (! empty($filters[$carryKey]))
                    <input type="hidden" name="{{ $carryKey }}" value="{{ $filters[$carryKey] }}">
                @endif
            @endforeach
            <input type="hidden" name="bulan" id="sitera-export-bulan" value="{{ $activeBulan }}">

            <div class="sitera-export-summary">
                <strong>Cakupan filter terbawa</strong>
                <p>{{ count($activeChips) > 0 ? implode(' · ', $activeChips) : 'Semua wilayah & semua status laporan terkirim.' }}</p>
            </div>

            <div class="sitera-export-grid">
                <div class="sitera-export-field">
                    <label for="sitera-export-month">Bulan kirim</label>
                    <select id="sitera-export-month">
                        <option value="" @selected($selectedMonth === '')>Semua bulan (rekap penuh)</option>
                        @foreach ($monthNames as $monthNum => $monthName)
                            <option value="{{ $monthNum }}" @selected($selectedMonth === $monthNum)>{{ $monthName }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sitera-export-field">
                    <label for="sitera-export-year">Tahun</label>
                    <select id="sitera-export-year">
                        @foreach ($yearOptions as $yearOption)
                            <option value="{{ $yearOption }}" @selected($selectedYear === (int) $yearOption)>{{ $yearOption }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="sitera-export-divider"><span>atau tentukan rentang tanggal kirim</span></div>

            <div class="sitera-export-grid">
                <div class="sitera-export-field">
                    <label for="sitera-export-from">Dari tanggal</label>
                    <input id="sitera-export-from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}">
                </div>
                <div class="sitera-export-field">
                    <label for="sitera-export-to">Sampai tanggal</label>
                    <input id="sitera-export-to" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}">
                </div>
            </div>

            <p class="sitera-export-note">Memilih bulan tertentu akan memfilter tanggal kirim pada bulan tersebut agar ukuran file Excel tetap ringkas. Rentang tanggal dikosongkan otomatis saat memilih bulan tertentu.</p>

            <div class="sitera-export-foot">
                <button class="btn btn-outline btn-sm" type="button" data-export-modal-close>Batal</button>
                <button class="btn btn-primary btn-sm" type="submit">Unduh Excel (.xlsx) ↧</button>
            </div>
        </form>
    </div>
</div>

<script>
(() => {
    if (window.__siteraExportModalInit) return;
    window.__siteraExportModalInit = true;

    const getModal = () => document.getElementById('sitera-export-modal');
    const syncMonthField = () => {
        const monthEl = document.getElementById('sitera-export-month');
        const yearEl = document.getElementById('sitera-export-year');
        const hiddenBulan = document.getElementById('sitera-export-bulan');
        if (!monthEl || !yearEl || !hiddenBulan) return;
        const m = monthEl.value;
        const y = yearEl.value;
        hiddenBulan.value = m && y ? `${y}-${m}` : '';
        yearEl.disabled = !m;
        if (m) {
            const fromEl = document.getElementById('sitera-export-from');
            const toEl = document.getElementById('sitera-export-to');
            if (fromEl) fromEl.value = '';
            if (toEl) toEl.value = '';
        }
    };

    const openModal = () => {
        const modal = getModal();
        if (!modal) return;
        if (modal.parentElement !== document.body) {
            document.body.appendChild(modal);
        }
        syncMonthField();
        modal.hidden = false;
        document.body.classList.add('export-modal-open');
        const monthEl = document.getElementById('sitera-export-month');
        if (monthEl) monthEl.focus();
    };

    const closeModal = () => {
        const modal = getModal();
        if (!modal) return;
        modal.hidden = true;
        document.body.classList.remove('export-modal-open');
    };

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-export-modal-trigger="sitera-export-modal"]');
        if (trigger) {
            event.preventDefault();
            openModal();
            return;
        }
        const closeBtn = event.target.closest('[data-export-modal-close]');
        if (closeBtn) {
            closeModal();
            return;
        }
        const modal = getModal();
        if (modal && !modal.hidden && event.target === modal) {
            closeModal();
        }
    });

    document.addEventListener('change', (event) => {
        if (event.target.id === 'sitera-export-month' || event.target.id === 'sitera-export-year') {
            syncMonthField();
        }
        if ((event.target.id === 'sitera-export-from' || event.target.id === 'sitera-export-to') && event.target.value) {
            const monthEl = document.getElementById('sitera-export-month');
            const hiddenBulan = document.getElementById('sitera-export-bulan');
            if (monthEl) monthEl.value = '';
            if (hiddenBulan) hiddenBulan.value = '';
            const yearEl = document.getElementById('sitera-export-year');
            if (yearEl) yearEl.disabled = true;
        }
    });

    document.addEventListener('submit', (event) => {
        if (event.target && event.target.id === 'sitera-export-form') {
            syncMonthField();
            const hiddenBulan = document.getElementById('sitera-export-bulan');
            if (hiddenBulan && !hiddenBulan.value) {
                hiddenBulan.disabled = true;
                setTimeout(() => { hiddenBulan.disabled = false; }, 400);
            }
            const fromEl = document.getElementById('sitera-export-from');
            const toEl = document.getElementById('sitera-export-to');
            if (fromEl && !fromEl.value) {
                fromEl.disabled = true;
                setTimeout(() => { fromEl.disabled = false; }, 400);
            }
            if (toEl && !toEl.value) {
                toEl.disabled = true;
                setTimeout(() => { toEl.disabled = false; }, 400);
            }
            setTimeout(closeModal, 250);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            const modal = getModal();
            if (modal && !modal.hidden) {
                closeModal();
            }
        }
    });
})();
</script>
