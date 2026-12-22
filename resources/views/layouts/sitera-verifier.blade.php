<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#086288"><meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Area Verifikator — SITERA')</title>
    <link rel="icon" type="image/webp" href="{{ asset('sitera/sitera-logo.webp') }}">
    <link rel="stylesheet" href="{{ asset('sitera/theme.css') }}">
    <link rel="stylesheet" href="{{ asset('sitera/pelapor-review.css') }}?v={{ filemtime(public_path('sitera/pelapor-review.css')) }}">
    <link rel="stylesheet" href="{{ asset('sitera/verifikator-review.css') }}?v={{ filemtime(public_path('sitera/verifikator-review.css')) }}">
    <style>
        .status.sesuai,.status.done{background:var(--green-soft);color:var(--green)}.status.tidak-sesuai,.status.revision{background:var(--red-soft);color:var(--red)}.status.menunggu-pemeriksaan,.status.waiting{background:var(--blue-soft);color:var(--blue)}.activity-item{text-decoration:none;color:inherit}.queue-row-action,.action-link{text-decoration:none;cursor:pointer}.review-note-label{display:flex;justify-content:space-between;gap:8px}.pagination{display:flex;justify-content:flex-end;gap:5px;padding:12px 16px}.pagination a,.pagination span{display:inline-flex;padding:6px 9px;border:1px solid var(--line);border-radius:5px;color:#587482;text-decoration:none;font-size:9px}.pagination .active span{background:var(--blue-soft);color:var(--blue)}.empty-state{padding:25px 16px;text-align:center;color:#81949c;font-size:10px}.table-bottom{padding:10px 18px;border-top:1px solid #edf2f4;color:#84969d;font-size:9px}
    </style>
    <link rel="stylesheet" href="{{ asset('css/mobile-shell.css') }}?v={{ filemtime(public_path('css/mobile-shell.css')) }}">
    @stack('styles')
</head>
<body>
<div class="prototype-ribbon"><span class="live-dot"></span> SITERA · AREA VERIFIKATOR <span class="ribbon-divider">•</span> DATA OPERASIONAL</div>
<header class="app-header">
    <a class="brand" href="{{ route('dashboard') }}" aria-label="SITERA beranda"><span class="brand-logo"><img src="{{ asset('sitera/sitera-logo.webp') }}" alt="Logo Irigasi Pertanian"></span><span class="brand-copy"><strong>SITERA</strong><small>Sistem Informasi Rekapitulasi & Pemantauan Kegiatan Irigasi Pertanian</small></span></a>
    <div class="header-right">
        <button class="sidebar-toggle" id="sidebar-toggle" type="button" aria-label="Buka menu navigasi" aria-controls="main-nav" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button>
        <span class="internal-tag"><span></span> Sistem internal</span>
        @include('partials.notification-button')
        <div class="profile"><span class="avatar">{{ strtoupper(substr(auth()->user()->name, 0, 2)) }}</span><span class="profile-copy"><strong>{{ auth()->user()->name }}</strong><small>Verifikator Pusat</small></span></div>
        @include('partials.logout-button')
    </div>
</header>
<nav class="main-nav" id="main-nav" aria-label="Navigasi Verifikator">
    <a class="nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}"><span class="nav-icon">@include('partials.icon', ['name' => 'home'])</span>Ringkasan</a>
    <a class="nav-item {{ request()->routeIs('verification.index') || request()->routeIs('verification.show') ? 'active' : '' }}" href="{{ route('verification.index') }}"><span class="nav-icon">@include('partials.icon', ['name' => 'file-text'])</span>Antrean Pemeriksaan <span class="nav-count">{{ \App\Models\Report::query()->where('status', 'TERKIRIM')->whereDoesntHave('verifications', fn ($v) => $v->whereColumn('report_verifications.versi', 'reports.versi'))->count() }}</span></a>
    <a class="nav-item {{ request()->routeIs('verification.history') ? 'active' : '' }}" href="{{ route('verification.history') }}"><span class="nav-icon">@include('partials.icon', ['name' => 'clock'])</span>Riwayat Pemeriksaan</a>
    @include('partials.sidebar-watermark')
</nav>
<div class="sidebar-backdrop" id="sidebar-backdrop" hidden></div>
<main class="workspace">
    @sectionMissing('suppress_layout_errors')
        @include('layouts.filter-errors')
    @endif
    @yield('content')
    <footer class="app-footer"><span>© {{ now()->year }} SITERA · Kementerian Pertanian</span><span>Ruang Verifikator · hak akses pemeriksaan</span></footer>
</main>
<script src="{{ asset('sitera/sidebar.js') }}"></script>
<script src="{{ asset('sitera/ux-enhance.js') }}" defer></script>
@stack('scripts')
<script src="{{ asset('sitera/filter-controls.js') }}"></script>
@include('partials.customer-help')
</body>
</html>
  
  
  
  
  
  
  
  
  
  
  