<section class="filter-panel panel" aria-label="Filter rekapitulasi"><div class="filter-panel-heading"><div><strong>Filter rekapitulasi</strong><small>Filter dapat digabungkan; kartu dan daftar mengikuti pilihan yang sama. Diagram CPCL memiliki cakupan tersendiri.</small></div><a class="btn btn-outline btn-sm" href="{{ $resetAction ?? route('dashboard') }}">Reset filter</a></div><form data-cascade-filters class="toolbar leader-filters" method="get" action="{{ $filterAction }}"><label class="search-control"><span>@include('partials.icon', ['name' => 'search'])</span><input name="q" type="search" value="{{ $filters['q'] ?? '' }}" placeholder="Cari ID laporan, kelompok tani, atau Nama DI" aria-label="Cari laporan"></label>
<select class="filter-control" name="provinsi" aria-label="Filter provinsi"><option value="">Semua provinsi</option>@foreach ($provinces as $province)<option value="{{ $province }}" @selected(($filters['provinsi'] ?? '') === $province)>{{ $province }}</option>@endforeach</select>
<select class="filter-control" name="kabupaten" aria-label="Filter kabupaten/kota"><option value="">Semua kabupaten/kota</option>@foreach ($regencies as $regency)<option value="{{ $regency }}" @selected(($filters['kabupaten'] ?? '') === $regency)>{{ $regency }}</option>@endforeach</select>
<select class="filter-control" name="kecamatan" aria-label="Filter kecamatan"><option value="">Semua kecamatan</option>@foreach ($districts as $district)<option value="{{ $district }}" @selected(($filters['kecamatan'] ?? '') === $district)>{{ $district }}</option>@endforeach</select>
<select class="filter-control" name="desa" aria-label="Filter desa/kelurahan"><option value="">Semua desa/kelurahan</option>@foreach ($villages as $village)<option value="{{ $village }}" @selected(($filters['desa'] ?? '') === $village)>{{ $village }}</option>@endforeach</select>
<select class="filter-control" name="kelompok" aria-label="Filter kelompok tani"><option value="">Semua kelompok tani</option>@foreach ($groups as $group)<option value="{{ $group }}" @selected(($filters['kelompok'] ?? '') === $group)>{{ $group }}</option>@endforeach</select>
<select class="filter-control" name="nama_di" aria-label="Filter Nama DI"><option value="">Semua Nama DI</option>@foreach ($irrigationAreas as $area)<option value="{{ $area }}" @selected(($filters['nama_di'] ?? '') === $area)>{{ $area }}</option>@endforeach</select>
<select class="filter-control" name="status" aria-label="Filter status"><option value="">Semua status</option><option value="DRAF" @selected(($filters['status'] ?? '') === 'DRAF')>Draf</option><option value="MENUNGGU" @selected(($filters['status'] ?? '') === 'MENUNGGU')>Menunggu pemeriksaan</option><option value="TIDAK_SESUAI" @selected(($filters['status'] ?? '') === 'TIDAK_SESUAI')>Tidak sesuai</option><option value="SESUAI" @selected(($filters['status'] ?? '') === 'SESUAI')>Sesuai</option></select>
@php
    $monthNames = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
    $currentYear = now()->year;
    $monthYears = [$currentYear, $currentYear - 1];
    $selectedBulan = (string) ($filters['bulan'] ?? '');
    $selectedInGroup = false;
@endphp
<select class="filter-control" name="bulan" aria-label="Filter bulan kirim">
    <option value="">Semua bulan</option>
    @foreach ($monthYears as $yr)
        <optgroup label="{{ $yr }}">
            @foreach ($monthNames as $num => $name)
                @php($val = sprintf('%04d-%02d', $yr, $num))
                @if ($selectedBulan === $val) @php($selectedInGroup = true) @endif
                <option value="{{ $val }}" @selected($selectedBulan === $val)>{{ $name }} {{ $yr }}</option>
            @endforeach
        </optgroup>
    @endforeach
    @if ($selectedBulan !== '' && ! $selectedInGroup)
        <option value="{{ $selectedBulan }}" selected>{{ $selectedBulan }}</option>
    @endif
</select>
<label class="date-filter"><span>Tanggal kirim · Dari</span><input class="filter-control" name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}"></label><label class="date-filter"><span>Tanggal kirim · Sampai</span><input class="filter-control" name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}"></label>
<select class="filter-control sort-filter" name="sort" aria-label="Urutkan data"><option value="updated-desc" @selected(($filters['sort'] ?? 'updated-desc') === 'updated-desc')>Pembaruan terbaru</option><option value="updated-asc" @selected(($filters['sort'] ?? '') === 'updated-asc')>Pembaruan terlama</option><option value="kab-asc" @selected(($filters['sort'] ?? '') === 'kab-asc')>Kabupaten A–Z</option><option value="kab-desc" @selected(($filters['sort'] ?? '') === 'kab-desc')>Kabupaten Z–A</option><option value="group-asc" @selected(($filters['sort'] ?? '') === 'group-asc')>Kelompok A–Z</option><option value="group-desc" @selected(($filters['sort'] ?? '') === 'group-desc')>Kelompok Z–A</option><option value="di-asc" @selected(($filters['sort'] ?? '') === 'di-asc')>Nama DI A–Z</option><option value="di-desc" @selected(($filters['sort'] ?? '') === 'di-desc')>Nama DI Z–A</option></select><input type="hidden" name="chart_scope" value="{{ $chartScope }}"><button class="btn btn-primary btn-sm" type="submit">Terapkan</button></form><div class="filter-feedback"><span>{{ $reports->total() }} laporan cocok · ringkasan dan tabel menggunakan filter yang sama</span><strong>{{ $reports->total() }} laporan</strong></div></section>
  
  
  
  
  
  