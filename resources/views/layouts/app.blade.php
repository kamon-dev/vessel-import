<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Dashboard') — VessTrack Import</title>
    <meta name="description" content="Aplikasi manajemen jadwal vessel import material dan part number, booking kontainer, auto-routing ETD/ETA, histori perjalanan, alert keterlambatan, dan display monitoring kapal.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/vesstrack.css') }}">
    @stack('head')
</head>
<body>
<div class="app-shell">
    <!-- Sidebar Navigation -->
    <aside class="sidebar" id="appSidebar">
        <div class="sidebar-brand">
            <div class="brand-mark" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M2 20c2 0 3-1 5-1s3 1 5 1 3-1 5-1 3 1 5 1"/>
                    <path d="M4 17l-1.5-5.5L12 8l9.5 3.5L20 17"/>
                    <path d="M12 8V3h4l-1.5 2.5L16 8"/>
                </svg>
            </div>
            <div>
                <div class="brand-title">VessTrack Import</div>
                <div class="brand-sub">Vessel &amp; Material Control</div>
            </div>
        </div>

        <nav class="sidebar-nav" aria-label="Navigasi Utama">
            <div class="nav-section-label">Operasional</div>
            <a href="{{ route('dashboard') }}" class="nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}" id="nav-dashboard">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                <span>Dashboard</span>
            </a>

            <a href="{{ route('shipments.index') }}" class="nav-item {{ request()->routeIs('shipments.index') || request()->routeIs('shipments.show') || request()->routeIs('shipments.confirm-booking.*') ? 'active' : '' }}" id="nav-shipments">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 17l1-9h16l1 9"/><path d="M7 8V5h10v3"/><path d="M2 20c2 0 3-1 5-1s3 1 5 1 3-1 5-1 3 1 5 1"/></svg>
                <span>Schedule Shipments</span>
            </a>

            <a href="{{ route('shipments.create') }}" class="nav-item {{ request()->routeIs('shipments.create') ? 'active' : '' }}" id="nav-draft">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg>
                <span>Buat Draft Booking</span>
            </a>

            <div class="nav-section-label">Tracking &amp; Alerts</div>
            <a href="{{ route('alerts.index') }}" class="nav-item {{ request()->routeIs('alerts.*') ? 'active' : '' }}" id="nav-alerts">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                <span>Notifikasi &amp; Delay</span>
                @if(($navUnreadAlertsCount ?? 0) > 0)
                    <span class="nav-badge">{{ $navUnreadAlertsCount }}</span>
                @endif
            </a>

            <a href="{{ route('logs.index') }}" class="nav-item {{ request()->routeIs('logs.*') ? 'active' : '' }}" id="nav-logs">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                <span>Histori Perjalanan</span>
            </a>

            <div class="nav-section-label">Master Data</div>
            <a href="{{ route('master.parts') }}" class="nav-item {{ request()->routeIs('master.parts') ? 'active' : '' }}" id="nav-parts">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="M3.27 6.96L12 12.01l8.73-5.05M12 22.08V12"/></svg>
                <span>Master Part Number</span>
            </a>

            <a href="{{ route('master.vessels-routes') }}" class="nav-item {{ request()->routeIs('master.vessels-routes') ? 'active' : '' }}" id="nav-vessels-routes">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="6" cy="19" r="3"/><path d="M9 19h8.5a3.5 3.5 0 0 0 0-7h-11a3.5 3.5 0 0 1 0-7H15"/><circle cx="18" cy="5" r="3"/></svg>
                <span>Vessel, Port &amp; Rute</span>
            </a>
        </nav>

        <div class="sidebar-footer" style="display:flex; flex-direction:column; gap:6px;">
            <a href="{{ route('monitoring.display') }}" class="sidebar-tv-link" id="nav-monitoring-tv">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>
                <span>Display Monitoring Vessel</span>
            </a>
            <a href="{{ route('monitoring.display2') }}" class="sidebar-tv-link" id="nav-monitoring-tv2">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><polygon points="3 6 9 3 15 6 21 3 21 18 15 21 9 18 3 21"/><line x1="9" y1="3" x2="9" y2="18"/><line x1="15" y1="6" x2="15" y2="21"/></svg>
                <span>Monitoring 2 (Full Map)</span>
            </a>
        </div>
    </aside>

    <!-- Main Workspace Column -->
    <div class="main-column">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Buka Menu">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12h18M3 6h18M3 18h18"/></svg>
                </button>
                <div class="topbar-breadcrumb">
                    <span>VessTrack</span>
                    <span>/</span>
                    <strong>@yield('breadcrumb', 'Dashboard')</strong>
                </div>
            </div>

            <div class="topbar-actions">
                <form action="{{ route('shipments.sync-all') }}" method="POST" style="margin:0;">
                    @csrf
                    <button type="submit" class="btn btn-secondary btn-sm" id="topbar-sync-btn" title="Jalankan Auto-Update Status & Cek Delay untuk semua shipment aktif">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5M3 21v-5h5"/></svg>
                        <span>Auto-Sync Status</span>
                    </button>
                </form>

                <a href="{{ route('monitoring.display') }}" class="btn btn-secondary btn-sm" id="topbar-tv-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>
                    <span>Monitoring TV</span>
                </a>

                <a href="{{ route('monitoring.display2') }}" class="btn btn-secondary btn-sm" id="topbar-tv2-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="3 6 9 3 15 6 21 3 21 18 15 21 9 18 3 21"/><line x1="9" y1="3" x2="9" y2="18"/><line x1="15" y1="6" x2="15" y2="21"/></svg>
                    <span>Monitoring 2</span>
                </a>

                <div class="notif-wrapper">
                    <button type="button" class="notif-trigger" id="notifTriggerBtn" aria-label="Notifikasi Delay">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                        @if(($navUnreadAlertsCount ?? 0) > 0)
                            <span class="notif-count">{{ $navUnreadAlertsCount }}</span>
                        @endif
                    </button>
                    <div class="notif-dropdown" id="notifDropdown">
                        <div style="padding:12px 16px; border-bottom:1px solid var(--border-subtle); display:flex; align-items:center; justify-content:space-between;">
                            <strong style="font-size:13.5px;">Alert Jadwal Aktif</strong>
                            <a href="{{ route('alerts.index') }}" style="font-size:12px; font-weight:600;">Lihat Semua →</a>
                        </div>
                        <div style="max-height:320px; overflow-y:auto;">
                            @forelse($navRecentAlerts ?? [] as $alert)
                                <a href="{{ $alert->shipment ? route('shipments.show', [$alert->shipment, 'tab' => 'alerts']) : route('alerts.index') }}"
                                   style="display:block; padding:11px 16px; border-bottom:1px solid var(--border-subtle); color:inherit;">
                                    <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:3px;">
                                        <span class="badge {{ $alert->severity === 'critical' ? 'badge-danger' : 'badge-amber' }}">{{ $alert->type_label }}</span>
                                        <span style="font-size:11px; color:var(--ink-muted);">{{ $alert->triggered_at?->diffForHumans() }}</span>
                                    </div>
                                    <div style="font-size:12.5px; font-weight:600; color:var(--ink-primary);">{{ $alert->title }}</div>
                                    <div style="font-size:12px; color:var(--ink-secondary); margin-top:2px;">{{ \Illuminate\Support\Str::limit($alert->message, 95) }}</div>
                                </a>
                            @empty
                                <div style="padding:24px 16px; text-align:center; color:var(--ink-muted); font-size:12.5px;">
                                    Tidak ada alert keterlambatan aktif. Semua jadwal sesuai rencana.
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <main class="page-content">
            @if(session('success'))
                <div class="flash-banner flash-success" role="status">
                    <span>{{ session('success') }}</span>
                </div>
            @endif
            @if(session('error'))
                <div class="flash-banner flash-error" role="alert">
                    <span>{{ session('error') }}</span>
                </div>
            @endif
            @if($errors->any())
                <div class="flash-banner flash-error" role="alert">
                    <div>
                        <strong>Periksa kembali input Anda:</strong>
                        <ul style="margin:4px 0 0 18px; padding:0;">
                            @foreach($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>

<script>
    (function () {
        const menuBtn = document.getElementById('mobileMenuBtn');
        const sidebar = document.getElementById('appSidebar');
        if (menuBtn && sidebar) {
            menuBtn.addEventListener('click', () => sidebar.classList.toggle('open'));
        }

        const notifBtn = document.getElementById('notifTriggerBtn');
        const notifDrop = document.getElementById('notifDropdown');
        if (notifBtn && notifDrop) {
            notifBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                notifDrop.classList.toggle('open');
            });
            document.addEventListener('click', (e) => {
                if (!notifDrop.contains(e.target) && !notifBtn.contains(e.target)) {
                    notifDrop.classList.remove('open');
                }
            });
        }
    })();
</script>
@stack('scripts')
</body>
</html>
